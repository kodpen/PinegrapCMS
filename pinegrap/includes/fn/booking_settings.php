<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Settings > Bookings: what the category of the settings dialog reads and
 * writes for appointment bookings (includes/fn/bookings.php holds the model).
 *
 * Services and staff are rows of booking_services and booking_staff; the
 * policies (lead time, horizon, cancellation window, reschedule, hold
 * minutes, reminder hours, confirmation, slot step), the booking widget's
 * texts and the contact given to customers (booking_contact.php) are JSON
 * rows of config_text, booking_policy, booking_texts and booking_contact,
 * since the config row takes no new column. Every reader goes through
 * pg_booking_policy() and pg_booking_texts(), which clean what is stored, so
 * a hand-edited row or one written by an older build still reads as bounded
 * values.
 *
 * The weekly hours are a grid of two ranges a day; the dated exceptions are
 * typed as a range of days with one range of hours (none: the days off) and
 * stored day by day in the shape pg_booking_exceptions_clean() keeps.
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
 * A posted or stored number as an int inside its bounds; anything unreadable
 * is the lower bound.
 *
 * @param mixed $value
 * @param int   $min
 * @param int   $max
 * @return int
 */
function pg_booking_settings_int($value, $min, $max)
{
    if (is_bool($value)) {
        $value = $value ? 1 : 0;
    }

    if (!is_scalar($value) || (preg_match('/^\s*-?\d+\s*$/', (string) $value) !== 1)) {
        return $min;
    }

    return max($min, min($max, (int) $value));
}

/**
 * A typed text as plain text on one line, at most $length characters. Tags
 * are taken out, but a "<" that opens no tag (followed by no letter, "/",
 * "!" or "?") is text: strip_tags() alone took "<3 you" or "<12" and
 * everything after it. Such a "<" opens no tag in HTML either. Pure.
 *
 * @param mixed $value
 * @param int   $length
 * @return string
 */
function pg_booking_settings_plain($value, $length)
{
    $value = str_replace("\x01", '', is_scalar($value) ? (string) $value : '');

    // Again until nothing changes: taking "<b>" out of "<<b>i>" leaves "<i>".
    for ($pass = 0; $pass < 10; $pass++) {
        $kept = str_replace("\x01", '<', strip_tags((string) preg_replace('/<(?![a-zA-Z\/!?])/', "\x01", $value)));

        if ($kept === $value) {
            break;
        }

        $value = $kept;
    }

    if ($pass === 10) {
        $value = strip_tags($value);
    }

    return mb_substr(trim((string) preg_replace('/\s+/u', ' ', $value)), 0, (int) $length, 'UTF-8');
}

/**
 * The policies cleaned, every missing key at its default.
 *
 *   lead_minutes    how soon a slot may start, from now (0-43200)
 *   horizon_days    how far ahead slots are offered (1-730)
 *   cancel_hours    until how long before the start the visitor may cancel (0-720)
 *   reschedule      whether the visitor may move the booking through the manage link
 *   hold_minutes    how long a slot is held while the details are typed (2-60)
 *   reminder_hours  hours before the start a reminder goes, latest first, three at most (1-168)
 *   auto_confirm    a visitor's booking is confirmed at once; off, it waits as requested
 *   step_minutes    the distance between slot starts, 0 for the service's length (0, 5-240)
 *
 * @param mixed $input
 * @return array
 */
function pg_booking_settings_policy_clean($input)
{
    $input = is_array($input) ? $input : array();

    $value = function ($key, $default) use ($input) {
        return array_key_exists($key, $input) ? $input[$key] : $default;
    };

    $reminders = $value('reminder_hours', array(24, 2));

    if (is_scalar($reminders)) {
        $reminders = preg_split('/[\s,;]+/', (string) $reminders, -1, PREG_SPLIT_NO_EMPTY);
    }

    $hours = array();

    foreach ((array) $reminders as $reminder) {
        if (is_scalar($reminder) && (preg_match('/^\d+$/', trim((string) $reminder)) === 1)) {
            $reminder = (int) $reminder;
            if (($reminder >= 1) && ($reminder <= 168)) {
                $hours[$reminder] = $reminder;
            }
        }
    }

    // The nearest reminders are the ones a visitor needs; latest first.
    sort($hours);
    $hours = array_reverse(array_slice(array_values($hours), 0, 3));

    $step = pg_booking_settings_int($value('step_minutes', 0), 0, 240);

    if ($step > 0) {
        $step = max(5, (int) (round($step / 5) * 5));
    }

    return array(
        'lead_minutes'   => pg_booking_settings_int($value('lead_minutes', 120), 0, 43200),
        'horizon_days'   => pg_booking_settings_int($value('horizon_days', 60), 1, 730),
        'cancel_hours'   => pg_booking_settings_int($value('cancel_hours', 24), 0, 720),
        'reschedule'     => (bool) pg_booking_settings_int($value('reschedule', 1), 0, 1),
        'hold_minutes'   => pg_booking_settings_int($value('hold_minutes', 10), 2, 60),
        'reminder_hours' => $hours,
        'auto_confirm'   => (bool) pg_booking_settings_int($value('auto_confirm', 1), 0, 1),
        'step_minutes'   => $step,
    );
}

/**
 * The steps Times offered lists: the usual ones and the stored one when it is
 * none of them (an older build or a hand edit wrote it). Without it the
 * select showed its first option and the next save of any rule reset the
 * step to the service's length. Pure.
 *
 * @param mixed $stored step_minutes as pg_booking_settings_policy_clean() keeps it
 * @return int[] ascending
 */
function pg_booking_settings_step_choices($stored)
{
    $steps = array(0, 5, 10, 15, 20, 30, 45, 60, 90, 120);
    $stored = pg_booking_settings_policy_clean(array('step_minutes' => $stored))['step_minutes'];

    if (!in_array($stored, $steps, true)) {
        $steps[] = $stored;
        sort($steps);
    }

    return $steps;
}

/**
 * Whether the lead time is as long as the booking horizon or longer: no
 * start is then both late enough and near enough, so the widget offers no
 * time at all (pg_booking_slots()). Pure.
 *
 * @param int $lead_minutes
 * @param int $horizon_days
 * @return bool
 */
function pg_booking_settings_lead_beyond_horizon($lead_minutes, $horizon_days)
{
    return (int) $lead_minutes >= ((int) $horizon_days * 1440);
}

/**
 * The four number boxes of Booking rules as posted. An empty box keeps the
 * stored value; a minus sign, a decimal, text or a value out of the box's
 * bounds is refused (the reader would turn it into the lowest value, so a
 * cleared Booking horizon offered one day only). Pure.
 *
 * @param array $posted lead_minutes, horizon_days, hold_minutes, cancel_hours
 * @param array $stored as pg_booking_policy()
 * @return array values => key => int, bad => key => array(min, max)
 */
function pg_booking_settings_policy_numbers($posted, $stored)
{
    $bounds = array(
        'lead_minutes' => array(0, 43200),
        'horizon_days' => array(1, 730),
        'hold_minutes' => array(2, 60),
        'cancel_hours' => array(0, 720),
    );

    $posted = is_array($posted) ? $posted : array();
    $stored = pg_booking_settings_policy_clean($stored);
    $values = array();
    $bad = array();

    foreach ($bounds as $key => $range) {

        $value = (isset($posted[$key]) && is_scalar($posted[$key])) ? trim((string) $posted[$key]) : '';

        if ($value === '') {
            $values[$key] = $stored[$key];
        } elseif ((preg_match('/^\d+$/', $value) !== 1) || ((int) $value < $range[0]) || ((int) $value > $range[1])) {
            $values[$key] = $stored[$key];
            $bad[$key] = $range;
        } else {
            $values[$key] = (int) $value;
        }
    }

    return array('values' => $values, 'bad' => $bad);
}

/**
 * Whether the Reminders box as posted is refused: a figure that is no whole
 * number from 1 to 168, or more than three different ones. The reader drops
 * such a figure (pg_booking_settings_policy_clean()), so a typo saved fewer
 * reminders, or none, without a word. Empty sends none and is no mistake.
 * Pure.
 *
 * @param mixed $text
 * @return bool
 */
function pg_booking_settings_reminders_bad($text)
{
    if (!is_scalar($text)) {
        return true;
    }

    $hours = array();

    foreach (preg_split('/[\s,;]+/', (string) $text, -1, PREG_SPLIT_NO_EMPTY) as $figure) {

        if ((preg_match('/^\d{1,3}$/', $figure) !== 1) || ((int) $figure < 1) || ((int) $figure > 168)) {
            return true;
        }

        $hours[(int) $figure] = true;
    }

    return count($hours) > 3;
}

/**
 * The reminders that reach the customer when the booking can no longer be
 * changed online (pure): those sent at or inside the cancellation window.
 *
 * @param int[] $reminder_hours
 * @param int   $cancel_hours
 * @return int[] in the order given
 */
function pg_booking_settings_reminders_late($reminder_hours, $cancel_hours)
{
    return array_values(array_filter(array_map('intval', (array) $reminder_hours), function ($hours) use ($cancel_hours) {
        return $hours <= (int) $cancel_hours;
    }));
}

/**
 * The rules a site starts with where they differ from what a missing value
 * reads as (pure): a site that runs without stored rules keeps its reminders
 * at 24 and 2 hours. With the first one at 48 a customer hears of the booking
 * while the 24-hour cancellation window is still open.
 *
 * @return array as pg_booking_settings_policy_clean()
 */
function pg_booking_settings_start_policy()
{
    return pg_booking_settings_policy_clean(array('reminder_hours' => array(48, 2)));
}

/**
 * Writes the start values, for a new installation and for a design template
 * that brings the first services. Rules already stored stay as they are.
 *
 * @return bool whether they were written
 */
function pg_booking_settings_start()
{
    return pg_config_text_claim('booking_policy', '', json_encode(pg_booking_settings_start_policy()));
}

/**
 * The policies from their stored JSON text.
 *
 * @param string $json
 * @return array as pg_booking_settings_policy_clean()
 */
function pg_booking_settings_policy_read($json)
{
    $data = json_decode((string) $json, true);

    return pg_booking_settings_policy_clean(is_array($data) ? $data : array());
}

/**
 * The site's booking policies (config_text booking_policy).
 *
 * @return array as pg_booking_settings_policy_clean()
 */
function pg_booking_policy()
{
    return pg_booking_settings_policy_read(function_exists('pg_config_text') ? pg_config_text('booking_policy') : '');
}

/**
 * The booking widget's own texts: key => array(label, longest length). An
 * empty one is the widget's default wording.
 *
 * @return array
 */
function pg_booking_settings_text_fields()
{
    return array(
        'done'  => array(lang('Message after booking'), 500),
        'taken' => array(lang('Message when the time was just taken'), 300),
    );
}

/**
 * The widget's texts cleaned: known keys only, plain text, trimmed and
 * bounded; empty ones are left out.
 *
 * @param mixed $input
 * @return array key => text
 */
function pg_booking_settings_texts_clean($input)
{
    $input = is_array($input) ? $input : array();
    $clean = array();

    foreach (pg_booking_settings_text_fields() as $key => $field) {

        if (!isset($input[$key]) || !is_scalar($input[$key])) {
            continue;
        }

        $text = pg_booking_settings_plain($input[$key], $field[1]);

        if ($text !== '') {
            $clean[$key] = $text;
        }
    }

    return $clean;
}

/**
 * The widget's texts (config_text booking_texts).
 *
 * @return array key => text, as pg_booking_settings_texts_clean()
 */
function pg_booking_texts()
{
    $data = json_decode(function_exists('pg_config_text') ? pg_config_text('booking_texts') : '', true);

    return pg_booking_settings_texts_clean(is_array($data) ? $data : array());
}

/**
 * A typed price in minor units. The last separator is the decimal point when
 * one or two digits follow it, every other one groups thousands, so "12,50"
 * and "12.50" are both twelve fifty and "1.234" is one thousand two hundred
 * thirty-four. Null when the amount is above what the column holds.
 *
 * @param mixed $value
 * @return int|null
 */
function pg_booking_settings_price_cents($value)
{
    $value = (string) preg_replace('/[^0-9.,]/', '', is_scalar($value) ? (string) $value : '');

    if (preg_match('/[0-9]/', $value) !== 1) {
        return 0;
    }

    if (strlen((string) preg_replace('/[^0-9]/', '', $value)) > 12) {
        return null;
    }

    if (preg_match('/^(.*)([.,])([0-9]{1,2})$/', $value, $match) === 1) {
        $whole = (string) preg_replace('/[.,]/', '', $match[1]);
        $figure = (($whole === '') ? '0' : $whole) . '.' . $match[3];
    } else {
        $figure = (string) preg_replace('/[.,]/', '', $value);
    }

    // round(), never a cast: 0.29 * 100 is 28.999... as a float.
    $cents = round(((float) $figure) * 100);

    return ($cents > 2147483647) ? null : (int) $cents;
}

/**
 * Minor units as the price box shows them.
 *
 * @param int   $cents
 * @param array $separators decimal, thousands (pg_number_separators())
 * @return string
 */
function pg_booking_settings_price_text($cents, $separators)
{
    return number_format(((int) $cents) / 100, 2, (string) $separators['decimal'], (string) $separators['thousands']);
}

/**
 * The products a service's deposit may name, as the deposit picker lists
 * them: id => name, the first 2000 by name (the designed form's fee product
 * list, list_fee_products) without the Recycle Bin, and every product a
 * service's deposit already names, a deleted one included, so a picker never
 * loses its stored product (pg_booking_settings_deposit_choices() keeps the
 * deleted one to that service).
 *
 * @return array
 */
function pg_booking_settings_deposit_products()
{
    $read = function ($sql) {
        $products = array();

        foreach ((array) db_items($sql) as $row) {
            $products[(int) $row['id']] = (string) $row['name'];
        }

        return $products;
    };

    return pg_booking_settings_deposit_merge(
        $read("SELECT id, name FROM products
            WHERE (id > 0)" . pg_catalog_bin_live_sql('products') . "
            ORDER BY name ASC, id ASC LIMIT 2000"),
        $read("SELECT products.id, products.name FROM products
            INNER JOIN booking_services ON booking_services.deposit_product_id = products.id
            GROUP BY products.id, products.name"));
}

/**
 * The deposit picker's products: the listed ones and the ones a deposit
 * names, once each, by name (any case), then by id. Pure.
 *
 * @param array $listed id => name
 * @param array $named  id => name
 * @return array id => name
 */
function pg_booking_settings_deposit_merge($listed, $named)
{
    $products = (array) $listed + (array) $named;
    $ids = array_keys($products);

    usort($ids, function ($a, $b) use ($products) {
        return pg_geo_label_compare($products[$a], $products[$b]) ?: ($a - $b);
    });

    $sorted = array();

    foreach ($ids as $id) {
        $sorted[$id] = $products[$id];
    }

    return $sorted;
}

/**
 * The deleted products a service's deposit still names: the ids of those in
 * the Recycle Bin.
 *
 * @return int[]
 */
function pg_booking_settings_deposit_binned_ids()
{
    if (pg_catalog_bin_ready() == false) {
        return array();
    }

    $ids = array();

    foreach ((array) db_items("SELECT DISTINCT products.id FROM products
        INNER JOIN booking_services ON booking_services.deposit_product_id = products.id
        WHERE products.recycled = '1'") as $row) {
        $ids[] = (int) $row['id'];
    }

    return $ids;
}

/**
 * The products one service's deposit picker offers: a deleted product only
 * where the service already names it, marked as deleted. Pure.
 *
 * @param array $products   id => name (pg_booking_settings_deposit_products())
 * @param array $binned_ids the ids in the Recycle Bin
 * @param int   $product_id the product the service names, 0 = none
 * @return array id => label
 */
function pg_booking_settings_deposit_choices($products, $binned_ids, $product_id)
{
    $choices = array();

    foreach ((array) $products as $id => $name) {
        if (!in_array((int) $id, (array) $binned_ids, true)) {
            $choices[(int) $id] = (string) $name;
        } elseif ((int) $id === (int) $product_id) {
            $choices[(int) $id] = $name . ' ' . lang('(deleted)');
        }
    }

    return $choices;
}

/**
 * Whether a posted new-service row was left empty.
 *
 * @param array $row
 * @return bool
 */
function pg_booking_settings_service_blank($row)
{
    return !isset($row['name']) || !is_scalar($row['name']) || (trim((string) $row['name']) === '');
}

/**
 * One posted service row as columns of booking_services, with the first box
 * that is wrong ('' when none): a name and a length of 5 minutes to a day are
 * needed, the buffers are at most eight hours. A row that carries the deposit
 * boxes (drawn once the deposit columns exist and the store is on) also
 * gives deposit and deposit_product_id (pg_booking_deposit_clean()); a row
 * without them leaves the stored deposit as it is. In the same way a row whose
 * "No staff member takes this service" was drawn (alone_seen) gives own_hours:
 * the weekly hours as JSON text, '' while staff members take the service. A
 * row that carries the Place box gives place.
 *
 * @param array $row name, description, length, before, after, price, enabled,
 *                   order, and place, deposit, deposit_product, alone when
 *                   drawn
 * @return array values => columns, error => box key, 'hours' for no hours at
 *               all, or ''
 */
function pg_booking_settings_service_clean($row)
{
    $row = is_array($row) ? $row : array();

    $text = function ($key, $length) use ($row) {
        return pg_booking_settings_plain(isset($row[$key]) ? $row[$key] : '', $length);
    };

    $length = isset($row['length']) ? $row['length'] : '';
    $price = pg_booking_settings_price_cents(isset($row['price']) ? $row['price'] : '');

    $values = array(
        'name'           => $text('name', 100),
        'description'    => $text('description', 255),
        'length_minutes' => pg_booking_settings_int($length, 0, 1440),
        'buffer_before'  => pg_booking_settings_int(isset($row['before']) ? $row['before'] : 0, 0, 480),
        'buffer_after'   => pg_booking_settings_int(isset($row['after']) ? $row['after'] : 0, 0, 480),
        'price'          => ($price === null) ? 0 : $price,
        'enabled'        => !empty($row['enabled']) ? 1 : 0,
        'sort_order'     => pg_booking_settings_int(isset($row['order']) ? $row['order'] : 0, 0, 65535),
    );

    $error = '';

    if ($values['name'] === '') {
        $error = 'name';
    } elseif ((pg_booking_settings_int($length, 0, 100000) < 5) || (pg_booking_settings_int($length, 0, 100000) > 1440)) {
        $error = 'length';
    } elseif ($price === null) {
        $error = 'price';
    }

    if (array_key_exists('place', $row)) {
        $values['place'] = $text('place', 255);
    }

    if (array_key_exists('deposit', $row)) {
        $deposit = pg_booking_deposit_clean(
            pg_booking_settings_price_cents($row['deposit']),
            isset($row['deposit_product']) ? $row['deposit_product'] : 0,
            $values['price']);

        $values += $deposit['values'];

        if ($error === '') {
            $error = $deposit['error'];
        }
    }

    if (!empty($row['alone_seen'])) {
        $hours = empty($row['alone']) ? array('hours' => array(), 'bad' => array()) : pg_booking_settings_hours_from_fields($row);

        $values['own_hours'] = $hours['hours'] ? (string) json_encode($hours['hours']) : '';

        if (($error === '') && !empty($row['alone']) && ($hours['bad'] || !$hours['hours'])) {
            $error = $hours['bad'] ? $hours['bad'][0] : 'hours';
        }
    }

    return array('values' => $values, 'error' => $error);
}

/**
 * The services no staff member takes once the save is done: as posted, else as
 * stored. Pure.
 *
 * @param array $rows  id or 'new' => columns (as pg_booking_settings_service_clean() values)
 * @param array $known id => stored row
 * @return array ids, and 'new'
 */
function pg_booking_settings_unstaffed($rows, $known)
{
    $unstaffed = array();

    foreach ($rows + $known as $id => $service) {
        if (pg_booking_unstaffed(array_key_exists('own_hours', $service) ? $service : ($known[$id] ?? array()))) {
            $unstaffed[] = $id;
        }
    }

    return $unstaffed;
}

/**
 * The id of a service's drawer in the Bookings pane: the service's id, or
 * 'new' for the add drawer.
 *
 * @param int|string $key
 * @return string
 */
function pg_booking_settings_service_drawer($key)
{
    return 'pgset-booking-service-' . $key;
}

/**
 * The id of a staff member's drawer in the Bookings pane: the user's id, or
 * 'new' for the add drawer.
 *
 * @param int|string $key
 * @return string
 */
function pg_booking_settings_member_drawer($key)
{
    return 'pgset-booking-member-' . $key;
}

/**
 * The drawer holding a box a save refused, so the pane opens it again: a
 * service's boxes sit in its drawer, a staff member's in theirs, the user to
 * add (booking_staff_add) and a new member's hours in the add drawer. '' for
 * a box drawn in the pane itself (a service's order) or a row that is no
 * service or member. Pure.
 *
 * @param string     $list  the posted list (booking_service, booking_staff, booking_staff_add)
 * @param int|string $row   the row's key: a service or user id, or 'new'
 * @param string     $error the box's key, as the save names it
 * @return string drawer id or ''
 */
function pg_booking_settings_error_drawer($list, $row, $error)
{
    if ($list === 'booking_staff_add') {
        return pg_booking_settings_member_drawer('new');
    }

    if (!is_scalar($row) || !is_scalar($error)) {
        return '';
    }

    $row = (string) $row;
    $error = (string) $error;
    $known = ($row === 'new') || (preg_match('/^[1-9]\d*$/', $row) === 1);

    if ($list === 'booking_service') {
        $boxes = array('name', 'length', 'before', 'after', 'price', 'deposit', 'deposit_product', 'description', 'place', 'enabled', 'alone');

        return ($known && (in_array($error, $boxes, true) || (preg_match('/^h[1-7][a-z]\d*$/', $error) === 1))) ? pg_booking_settings_service_drawer($row) : '';
    }

    if ($list === 'booking_staff') {
        $box = in_array($error, array('enabled', 'services', 'x_from'), true) || (preg_match('/^h[1-7][a-d]$/', $error) === 1);

        return ($known && $box) ? pg_booking_settings_member_drawer($row) : '';
    }

    return '';
}

/**
 * The weekly hours a member added to the staff starts with: their own
 * working days (ws_profiles.workdays, Team and working hours), else the
 * company's working week (ws_workweek()), else Monday to Friday; each day
 * from 09:00 to 17:00. The masks count Monday as bit 0; 0 or null is not
 * set. Pure.
 *
 * @param int|null $own      the member's own working days
 * @param int|null $workweek the company's working week
 * @return array ISO weekday => ranges, as pg_booking_hours_clean()
 */
function pg_booking_settings_new_member_hours($own, $workweek)
{
    $mask = ((int) $own & 127) ?: (((int) $workweek & 127) ?: 31);
    $hours = array();

    for ($day = 1; $day <= 7; $day++) {
        if (($mask & (1 << ($day - 1))) !== 0) {
            $hours[$day] = array(array('09:00', '17:00'));
        }
    }

    return $hours;
}

/**
 * A staff member's line in their row: whether they take bookings (or that
 * their panel account was deleted or switched off, $member['account'] as
 * pg_booking_settings_account_state()), how many
 * of the known services they take, and the days of their weekly hours in
 * the order the week starts on, a run of three days or more as "Mon–Fri" (in
 * a week starting on Sunday, "Sun–Thu"). Pure.
 *
 * @param array $member    a booking_staff row
 * @param int[] $known     the ids of the services
 * @param int   $first_day 0 (Sunday) or 1 (Monday), as the hours grid
 * @return string
 */
function pg_booking_settings_staff_line($member, $known, $first_day = 1)
{
    $short = array(1 => lang('Mon'), 2 => lang('Tue'), 3 => lang('Wed'), 4 => lang('Thu'), 5 => lang('Fri'), 6 => lang('Sat'), 7 => lang('Sun'));
    $count = count(pg_booking_settings_service_ids(pg_booking_json($member['service_ids'] ?? array()), array_map('intval', (array) $known)));
    $hours = pg_booking_hours_clean($member['hours'] ?? array());
    $runs = array();
    $previous = null;

    // Runs follow the week's positions, so Sunday joins Monday in a week
    // that starts on Sunday.
    foreach (pg_booking_settings_week_days($first_day) as $position => $day) {

        if (!isset($hours[$day])) {
            continue;
        }

        if (($previous !== null) && ($previous === $position - 1)) {
            $runs[count($runs) - 1][] = $day;
        } else {
            $runs[] = array($day);
        }

        $previous = $position;
    }

    $parts = array();

    foreach ($runs as $run) {
        if (count($run) >= 3) {
            $parts[] = $short[reset($run)] . '–' . $short[end($run)];
        } else {
            foreach ($run as $day) {
                $parts[] = $short[$day];
            }
        }
    }

    if ($count === 0) {
        $services = lang('No service');
    } elseif ($count === 1) {
        $services = lang('1 service');
    } else {
        $services = lang(array('string' => '{var:1} services', 'vars' => $count));
    }

    // A member whose panel account is gone or switched off is offered for no
    // booking whatever their switch says, so the line names that state.
    $account = (string) ($member['account'] ?? '');

    if ($account === 'deleted') {
        $state = lang('Panel account deleted');
    } elseif ($account === 'disabled') {
        $state = lang('Panel account switched off');
    } else {
        $state = !empty($member['enabled']) ? lang('Takes bookings') : lang('Takes no bookings');
    }

    return implode(' · ', array(
        $state,
        $services,
        $parts ? implode(', ', $parts) : lang('No weekly hours'),
    ));
}

/**
 * A service's line in its row: its length, its price when it has one, and
 * whether it can be booked; a service switched off says only that.
 *
 * @param array  $service    a booking_services row
 * @param array  $separators decimal, thousands (pg_number_separators())
 * @param string $currency
 * @return string
 */
function pg_booking_settings_service_line($service, $separators, $currency)
{
    if (empty($service['enabled'])) {
        return lang('Switched off');
    }

    $parts = array(lang(array('string' => '{var:1} min', 'vars' => (int) ($service['length_minutes'] ?? 0))));

    if ((int) ($service['price'] ?? 0) > 0) {
        $parts[] = trim(pg_booking_settings_price_text((int) $service['price'], $separators) . ' ' . $currency);
    }

    $parts[] = lang('Can be booked');

    if (pg_booking_unstaffed($service)) {
        $parts[] = lang('No staff member');
    }

    return implode(' · ', $parts);
}

/**
 * The line of state of each folded row of the Bookings pane.
 *
 * @param array $services id => booking_services row
 * @param array $staff    user id => booking_staff row
 * @param array $policy   as pg_booking_policy()
 * @param array $texts    as pg_booking_texts()
 * @return array services, staff, policy, texts => line
 */
function pg_booking_settings_fold_lines($services, $staff, $policy, $texts)
{
    $count = function ($rows) {
        return count(array_filter((array) $rows, function ($row) {
            return !empty($row['enabled']);
        }));
    };

    $services = (array) $services;
    $bookable = $count($services);
    // A member whose panel account is gone or switched off takes no booking
    // whatever their switch says (pg_booking_settings_staff_line()).
    $taking = $count(array_filter((array) $staff, function ($member) {
        return (string) ($member['account'] ?? '') === '';
    }));
    $days = (int) ($policy['horizon_days'] ?? 0);

    if (!$services) {
        $services_line = lang('No service yet');
    } else {
        $services_line = lang(array(
            'string' => '{var:1} service{suffix:1}, {var:2} can be booked',
            'vars'   => array(count($services), $bookable),
            'suffix' => array((count($services) === 1) ? '' : 's'),
        ));
    }

    if ($taking === 0) {
        $staff_line = lang('Nobody takes bookings yet');
    } elseif ($taking === 1) {
        $staff_line = lang('1 takes bookings');
    } else {
        $staff_line = lang(array('string' => '{var:1} take bookings', 'vars' => $taking));
    }

    $filled = count(array_filter(array_intersect_key((array) $texts, pg_booking_settings_text_fields()), function ($text) {
        return trim((string) $text) !== '';
    }));

    return array(
        'services' => $services_line,
        'staff'    => $staff_line,
        'policy'   => lang(array('string' => 'Up to {var:1} day{suffix:1} ahead', 'vars' => $days, 'suffix' => array(($days === 1) ? '' : 's')))
            . ' · ' . (!empty($policy['auto_confirm']) ? lang('confirmed at once') : lang('staff confirm each booking')),
        'texts'    => ($filled > 0)
            ? lang(array('string' => '{var:1} of {var:2} texts set', 'vars' => array($filled, count(pg_booking_settings_text_fields()))))
            : lang('The widget\'s own wording'),
    );
}

/**
 * The ISO weekdays in the order the week starts on.
 *
 * @param int $first_day 0 (Sunday) or 1 (Monday), as date('w') counts
 * @return int[]
 */
function pg_booking_settings_week_days($first_day)
{
    return ((int) $first_day === 0) ? array(7, 1, 2, 3, 4, 5, 6) : array(1, 2, 3, 4, 5, 6, 7);
}

/**
 * The name of a weekly grid box: h<day> and a letter, a-b the first range of
 * an ISO weekday, c-d the second, e-f the third and so on; past z, z and the
 * position. Pure.
 *
 * @param int $day      ISO weekday
 * @param int $position 0 for the first range's start
 * @return string
 */
function pg_booking_settings_box_key($day, $position)
{
    $position = (int) $position;

    return 'h' . (int) $day . (($position < 26) ? chr(97 + $position) : 'z' . $position);
}

/**
 * The weekly hours grid read back: h<day>a-h<day>b is the first range of an
 * ISO weekday, h<day>c-h<day>d the second, and further pairs (e-f, ...) the
 * ranges the grid drew past two (pg_booking_settings_box_key()). A day with
 * both boxes of a range empty has no such range; a range with one box, an
 * unreadable time or an end not after the start is named in bad (its box
 * that is wrong). An end of 00:00 is the end of the day (24:00).
 *
 * @param array $fields
 * @return array hours => as pg_booking_hours_clean(), bad => box keys
 */
function pg_booking_settings_hours_from_fields($fields)
{
    $fields = is_array($fields) ? $fields : array();
    $hours = array();
    $bad = array();

    $value = function ($key) use ($fields) {
        return (isset($fields[$key]) && is_scalar($fields[$key])) ? trim((string) $fields[$key]) : '';
    };

    for ($day = 1; $day <= 7; $day++) {

        // The first two ranges are always read; a further pair only while
        // the grid posted it, as it draws every stored range.
        for ($position = 0; ($position < 4) || array_key_exists(pg_booking_settings_box_key($day, $position), $fields) || array_key_exists(pg_booking_settings_box_key($day, $position + 1), $fields); $position += 2) {

            $from_key = pg_booking_settings_box_key($day, $position);
            $to_key = pg_booking_settings_box_key($day, $position + 1);
            $from = $value($from_key);
            $to = $value($to_key);

            if (($from === '') && ($to === '')) {
                continue;
            }

            $start = pg_booking_minutes($from);
            $end = pg_booking_minutes($to);

            // A time box ends at 23:59 and cannot post 24:00: an end of
            // 00:00 is the end of the day.
            if ($end === 0) {
                $end = 1440;
                $to = '24:00';
            }

            if ($start === null) {
                $bad[] = $from_key;
            } elseif (($end === null) || ($end <= $start)) {
                $bad[] = $to_key;
            } else {
                $hours[$day][] = array($from, $to);
            }
        }
    }

    return array('hours' => pg_booking_hours_clean($hours), 'bad' => $bad);
}

/**
 * A range's end as a time box shows it: the end of the day (24:00) as 00:00.
 *
 * @param string $end 'HH:MM'
 * @return string
 */
function pg_booking_settings_box_end($end)
{
    return ($end === '24:00') ? '00:00' : $end;
}

/**
 * The weekly hours as the grid's boxes: ISO weekday => array(from 1, to 1,
 * from 2, to 2, ...), four boxes at least and two more for each range past
 * two, so a day with more ranges (from another writer or a hand edit) shows
 * every one and a save keeps them.
 *
 * @param mixed $hours
 * @return array
 */
function pg_booking_settings_hours_fields($hours)
{
    $hours = pg_booking_hours_clean($hours);
    $fields = array();

    for ($day = 1; $day <= 7; $day++) {

        $boxes = array();

        // A time box cannot show 24:00 and would come back empty: the end
        // of the day is shown as 00:00, which the save reads as 24:00.
        foreach ((isset($hours[$day]) ? $hours[$day] : array()) as $range) {
            $boxes[] = $range[0];
            $boxes[] = pg_booking_settings_box_end($range[1]);
        }

        $fields[$day] = array_pad($boxes, 4, '');
    }

    return $fields;
}

/**
 * The exception rows read back as day-by-day exceptions. A row is a first
 * day, an optional last day, and an optional range of hours: without hours
 * every day of the row is a day off. Days before today are dropped. A row
 * with an unreadable first day, a last day before the first or a broken
 * range of hours is named in bad by its index; a row covering more than 366
 * days from today on is named in long and writes nothing (it was cut at a
 * year without a word). A later row wins over an earlier one on the same
 * day, but rows with hours over exactly the same days join their ranges:
 * that is how pg_booking_settings_exception_rows() draws a day of several.
 *
 * @param array  $from  first days 'YYYY-MM-DD'
 * @param array  $to    last days, '' for one day
 * @param array  $open  start of the hours, '' for a day off
 * @param array  $close end of the hours
 * @param string $today 'YYYY-MM-DD' in the site's zone
 * @return array exceptions => as pg_booking_exceptions_clean(), bad => row indexes, long => row indexes
 */
function pg_booking_settings_exceptions_from_rows($from, $to, $open, $close, $today)
{
    $pick = function ($list, $index) {
        return (is_array($list) && isset($list[$index]) && is_scalar($list[$index])) ? trim((string) $list[$index]) : '';
    };

    $exceptions = array();
    $owner = array();
    $bad = array();
    $long = array();
    $utc = new DateTimeZone('UTC');

    foreach (array_keys(is_array($from) ? $from : array()) as $index) {

        $first = $pick($from, $index);
        $last = $pick($to, $index);
        $start = $pick($open, $index);
        $end = $pick($close, $index);

        if (($first === '') && ($last === '') && ($start === '') && ($end === '')) {
            continue;
        }

        if (!pg_booking_date_valid($first) || (($last !== '') && (!pg_booking_date_valid($last) || ($last < $first)))) {
            $bad[] = $index;
            continue;
        }

        $ranges = array();

        if (($start !== '') || ($end !== '')) {

            // As in the weekly grid, an end of 00:00 is the end of the day.
            if (pg_booking_minutes($end) === 0) {
                $end = '24:00';
            }

            $ranges = pg_booking_ranges_clean(array(array($start, $end)));

            if (!$ranges) {
                $bad[] = $index;
                continue;
            }
        }

        // The days counted start at today: a first day in the past does not
        // make a row long, only the days still ahead do.
        $stop = ($last === '') ? $first : $last;
        $day = new DateTime(max($first, (string) $today) . ' 12:00:00', $utc);

        if (($stop >= $day->format('Y-m-d')) && ((int) $day->diff(new DateTime($stop . ' 12:00:00', $utc))->days >= 366)) {
            $long[] = $index;
            continue;
        }

        $span = $first . '|' . $stop;

        for (; $day->format('Y-m-d') <= $stop; $day->modify('+1 day')) {

            $date = $day->format('Y-m-d');

            if ($ranges && isset($owner[$date]) && ($owner[$date] === $span)) {
                $exceptions[$date] = pg_booking_ranges_clean(array_merge($exceptions[$date], $ranges));
            } else {
                $exceptions[$date] = $ranges;
            }

            $owner[$date] = $ranges ? $span : '';
        }
    }

    return array('exceptions' => pg_booking_exceptions_clean($exceptions), 'bad' => $bad, 'long' => $long);
}

/**
 * The stored exceptions from today on as the screen's rows: following days
 * with the same hours become one row (to '' when it is one day); a day with
 * several ranges is one row per range over the same days, so every range is
 * shown and a save keeps it.
 *
 * @param mixed  $exceptions
 * @param string $today 'YYYY-MM-DD'
 * @return array list of array(from, to, open, close)
 */
function pg_booking_settings_exception_rows($exceptions, $today)
{
    $groups = array();
    $previous = '';

    foreach (pg_booking_exceptions_clean($exceptions) as $date => $ranges) {

        if ($date < $today) {
            continue;
        }

        $last = count($groups) - 1;

        if (($last >= 0) && ($previous !== '')
            && (gmdate('Y-m-d', strtotime($previous . ' 12:00:00 UTC') + 86400) === $date)
            && ($groups[$last]['ranges'] === $ranges)) {
            $groups[$last]['to'] = $date;
        } else {
            $groups[] = array('from' => $date, 'to' => '', 'ranges' => $ranges);
        }

        $previous = $date;
    }

    $rows = array();

    foreach ($groups as $group) {

        if (!$group['ranges']) {
            $rows[] = array('from' => $group['from'], 'to' => $group['to'], 'open' => '', 'close' => '');
            continue;
        }

        foreach ($group['ranges'] as $range) {
            $rows[] = array('from' => $group['from'], 'to' => $group['to'], 'open' => $range[0], 'close' => pg_booking_settings_box_end($range[1]));
        }
    }

    return $rows;
}

/**
 * A staff member's posted services as ids of known services, ascending.
 *
 * @param mixed $ids
 * @param int[] $known
 * @return int[]
 */
function pg_booking_settings_service_ids($ids, $known)
{
    $clean = array();

    foreach ((is_array($ids) ? $ids : array()) as $id) {
        if (is_scalar($id) && (preg_match('/^\d+$/', (string) $id) === 1) && in_array((int) $id, $known, true)) {
            $clean[(int) $id] = (int) $id;
        }
    }

    sort($clean);

    return array_values($clean);
}

/**
 * Every service, in its order.
 *
 * @return array id => row
 */
function pg_booking_settings_services()
{
    return (array) db_items("SELECT * FROM booking_services ORDER BY sort_order, id", 'id');
}

/**
 * Every staff member with the name of the panel user and the state of their
 * panel account, in the order of names.
 *
 * @return array user id => row (+ person, account)
 */
function pg_booking_settings_staff()
{
    $rows = (array) db_items(
        "SELECT booking_staff.*, user.user_id AS account_user_id, user.user_username"
            . (pg_user_has_disabled_at() ? ', user.user_disabled_at' : '') . ", contacts.first_name, contacts.last_name, contacts.business_country
        FROM booking_staff
        LEFT JOIN user ON user.user_id = booking_staff.user_id
        LEFT JOIN contacts ON contacts.id = user.user_contact
        ORDER BY booking_staff.id");

    $staff = array();

    foreach ($rows as $row) {
        $row['person'] = pg_booking_settings_staff_person($row);
        $row['account'] = pg_booking_settings_account_state($row);
        $staff[(int) $row['user_id']] = $row;
    }

    uasort($staff, function ($a, $b) {
        return pg_geo_label_compare($a['person'], $b['person']);
    });

    return $staff;
}

/**
 * A staff member's name in the list: the panel user's name, else their
 * username; a member whose panel user was deleted is named by the id, as
 * the row has no name left and drew an empty row and drawer title. Pure.
 *
 * @param array $row booking_staff row with user_username, first_name, last_name,
 *                   business_country
 * @return string
 */
function pg_booking_settings_staff_person($row)
{
    $name = pg_user_display_name($row['first_name'] ?? '', $row['last_name'] ?? '', (string) ($row['user_username'] ?? ''), $row['business_country'] ?? '');

    if (trim($name) !== '') {
        return $name;
    }

    return lang(array('string' => 'Deleted user #{var:1}', 'vars' => (int) ($row['user_id'] ?? 0)));
}

/**
 * The state of a staff member's panel account: 'deleted' when the user row
 * is gone (account_user_id NULL from the LEFT JOIN), 'disabled' when it is
 * switched off (user_disabled_at > 0), '' when it can take bookings. Only a
 * member in one of the two states can be removed. Pure.
 *
 * @param array $row booking_staff row with account_user_id, user_disabled_at
 * @return string
 */
function pg_booking_settings_account_state($row)
{
    if (array_key_exists('account_user_id', $row) && ($row['account_user_id'] === null)) {
        return 'deleted';
    }

    return pg_user_is_disabled($row) ? 'disabled' : '';
}

/**
 * The condition of a staff member's bookings (booking_staff.id) still ahead
 * and not cancelled, done or missed. A visitor's hold counts only while it
 * lasts: one left behind stays in the table until somebody takes its start.
 *
 * @param int $staff_id
 * @param int $now
 * @return string
 */
function pg_booking_settings_ahead_where($staff_id, $now)
{
    return "bookings.staff_id = '" . (int) $staff_id . "'
            AND (bookings.status IN ('requested', 'confirmed') OR (bookings.status = 'held' AND bookings.hold_until >= '" . (int) $now . "'))
            AND bookings.end_at > '" . (int) $now . "'";
}

/**
 * How many bookings of a staff member are still ahead: a member with any is
 * not removed, so no booking to come loses its staff member.
 *
 * @param int $staff_id
 * @param int $now
 * @return int
 */
function pg_booking_settings_upcoming_bookings($staff_id, $now)
{
    return (int) db_value("SELECT COUNT(*) FROM bookings WHERE " . pg_booking_settings_ahead_where($staff_id, $now));
}

/**
 * Remove a staff member, by panel user id.
 *
 * @param int $user_id
 * @return bool false when the delete failed
 */
function pg_booking_settings_remove_staff($user_id)
{
    return (bool) db_q("DELETE FROM booking_staff WHERE user_id = ?", array((int) $user_id));
}

/**
 * The days a booking touches, each with the part of it that lies there: one
 * that runs over midnight has two, one that ends exactly at midnight is not
 * on the next. Pure.
 *
 * @param array        $row  start_at, end_at
 * @param DateTimeZone $zone
 * @return array 'YYYY-MM-DD' => [start, end]
 */
function pg_booking_settings_day_parts($row, $zone)
{
    $parts = array();
    $at = (int) $row['start_at'];

    do {
        $day = (new DateTime('@' . $at))->setTimezone($zone)->format('Y-m-d');
        $end = pg_booking_wall_time($day, '24:00', $zone);
        $parts[$day] = array($at, min($end, (int) $row['end_at']));
        $at = $end;
    } while ($at < (int) $row['end_at']);

    return $parts;
}

/**
 * How many of a staff member's bookings do not fit the dated exceptions a
 * save brings: those with a part on a day whose exception is new or changed
 * that does not lie inside one of its ranges (none on a day off). Pure.
 *
 * @param array        $rows   bookings with start_at, end_at
 * @param mixed        $before stored exceptions
 * @param mixed        $after  exceptions of the save
 * @param DateTimeZone $zone
 * @return int
 */
function pg_booking_settings_time_off_conflicts($rows, $before, $after, $zone)
{
    $before = pg_booking_exceptions_clean($before);
    $after = pg_booking_exceptions_clean($after);
    $count = 0;

    foreach ((array) $rows as $row) {
        foreach (pg_booking_settings_day_parts($row, $zone) as $day => $part) {
            if (!isset($after[$day]) || (isset($before[$day]) && ($before[$day] === $after[$day]))) {
                continue;
            }

            $fits = false;

            foreach ($after[$day] as $range) {
                $fits = $fits || (($part[0] >= pg_booking_wall_time($day, $range[0], $zone)) && ($part[1] <= pg_booking_wall_time($day, $range[1], $zone)));
            }

            if (!$fits) {
                $count++;
                break;
            }
        }
    }

    return $count;
}

/**
 * The times of a staff member's bookings still ahead, first to last, without
 * the visitors' holds.
 *
 * @param int $staff_id
 * @param int $now
 * @return array rows with start_at, end_at
 */
function pg_booking_settings_ahead_rows($staff_id, $now)
{
    return (array) db_items("SELECT start_at, end_at FROM bookings
        WHERE bookings.status <> 'held' AND " . pg_booking_settings_ahead_where($staff_id, $now) . "
        ORDER BY start_at");
}

/**
 * How many of a staff member's bookings a leave or a holiday of the Workspace
 * calendar falls on: its days are laid over them as days off. On a holiday a
 * day the member has special hours for is worked and leaves its bookings out
 * (pg_booking_ws_ranges()). Pure.
 *
 * @param array        $rows       pg_booking_settings_ahead_rows()
 * @param mixed        $exceptions the member's stored exceptions
 * @param string       $kind       leave or holiday
 * @param string       $from       first day, 'YYYY-MM-DD'
 * @param string       $to         last day
 * @param DateTimeZone $zone
 * @return array count, first (the earliest one's start, 0 without any)
 */
function pg_booking_settings_leave_bookings($rows, $exceptions, $kind, $from, $to, $zone)
{
    $worked = ($kind === 'holiday') ? array_filter(pg_booking_exceptions_clean($exceptions)) : array();
    $found = array('count' => 0, 'first' => 0);

    foreach ((array) $rows as $row) {
        $off = array_filter(array_keys(pg_booking_settings_day_parts($row, $zone)), function ($day) use ($from, $to, $worked) {
            return ($day >= $from) && ($day <= $to) && !isset($worked[$day]);
        });

        if (!$off) {
            continue;
        }

        $found['count']++;
        $found['first'] = $found['first'] ? min($found['first'], (int) $row['start_at']) : (int) $row['start_at'];
    }

    return $found;
}

/**
 * What a save's new days off leave standing, one sentence per staff member
 * whose bookings fall on them; plain text.
 *
 * @param array $staff pg_booking_settings_staff() before the save
 * @param array $saved the rows written: user id => exceptions among them
 * @param int   $now
 * @return string[]
 */
function pg_booking_settings_time_off_warnings($staff, $saved, $now)
{
    $zone = new DateTimeZone(date_default_timezone_get());
    $warnings = array();

    foreach ((array) $saved as $user_id => $values) {
        $member = $staff[(int) $user_id];

        if (pg_booking_exceptions_clean($member['exceptions']) === pg_booking_exceptions_clean($values['exceptions'])) {
            continue;
        }

        $rows = pg_booking_settings_ahead_rows((int) $member['id'], $now);
        $count = pg_booking_settings_time_off_conflicts($rows, $member['exceptions'], $values['exceptions'], $zone);

        if ($count > 0) {
            $warnings[] = lang(array(
                'string' => 'Bookings already made with {var:1} that the new days off or special hours leave out: {var:2}. They still stand and the customers were told nothing: look at them in Bookings.',
                'vars'   => array($member['person'], pg_format_number($count, 0)),
            ));
        }
    }

    return $warnings;
}

/**
 * The panel users who may be added as staff: every user of the panel (role
 * below 3) with an enabled account who is not one yet; a disabled one would
 * be offered for no booking.
 *
 * @param array $staff as pg_booking_settings_staff()
 * @return array user id => name
 */
function pg_booking_settings_candidates($staff)
{
    $rows = (array) db_items(
        "SELECT user.user_id, user.user_username, contacts.first_name, contacts.last_name, contacts.business_country
        FROM user
        LEFT JOIN contacts ON contacts.id = user.user_contact
        WHERE user.user_role < 3" . pg_user_enabled_sql('user') . "
        ORDER BY user.user_username");

    $people = array();

    foreach ($rows as $row) {
        if (!isset($staff[(int) $row['user_id']])) {
            $people[(int) $row['user_id']] = pg_user_display_name($row['first_name'], $row['last_name'], (string) $row['user_username'], $row['business_country']);
        }
    }

    uasort($people, function ($a, $b) {
        return pg_geo_label_compare($a, $b);
    });

    return $people;
}

/**
 * Write the services posted by the Services card: each existing row by its
 * id, each filled new row inserted. Runs after the check, so every row is
 * known to be right.
 *
 * @param array $rows id => columns (as pg_booking_settings_service_clean() values)
 * @param array $new  list of columns
 * @param int   $now
 * @return bool false when a write failed
 */
function pg_booking_settings_save_services($rows, $new, $now)
{
    $written = true;

    // The deposit columns arrive with 11.0.169; a row cleaned without the
    // deposit boxes carries no deposit and leaves the stored one alone.
    $deposit_ready = function_exists('pg_booking_deposit_ready') && pg_booking_deposit_ready();
    $deposit = function ($id, $values) use ($deposit_ready) {
        if ($deposit_ready && ((int) $id > 0) && array_key_exists('deposit', $values)) {
            return (bool) db_q("UPDATE booking_services SET deposit = ?, deposit_product_id = ? WHERE id = ?",
                array((int) $values['deposit'], (int) $values['deposit_product_id'], (int) $id));
        }

        return true;
    };

    // Carried only by a row whose drawer had the switch: the column is there.
    $own_hours = function ($id, $values) {
        if (((int) $id > 0) && array_key_exists('own_hours', $values)) {
            return (bool) db_q("UPDATE booking_services SET own_hours = NULLIF(?, '') WHERE id = ?", array($values['own_hours'], (int) $id));
        }

        return true;
    };

    // The place column arrives with 11.0.449.
    $place_ready = pg_booking_place_ready();
    $place = function ($id, $values) use ($place_ready) {
        if ($place_ready && ((int) $id > 0) && array_key_exists('place', $values)) {
            return (bool) db_q("UPDATE booking_services SET place = ? WHERE id = ?", array($values['place'], (int) $id));
        }

        return true;
    };

    foreach ($rows as $id => $values) {
        $written = db_q("UPDATE booking_services SET name = ?, description = ?, length_minutes = ?, buffer_before = ?, buffer_after = ?, price = ?, enabled = ?, sort_order = ?, updated_at = ? WHERE id = ?",
            array($values['name'], $values['description'], $values['length_minutes'], $values['buffer_before'], $values['buffer_after'], $values['price'], $values['enabled'], $values['sort_order'], (int) $now, (int) $id))
            && $deposit($id, $values) && $own_hours($id, $values) && $place($id, $values) && $written;
    }

    foreach ($new as $values) {
        $written = db_q("INSERT INTO booking_services (name, description, length_minutes, buffer_before, buffer_after, price, capacity, enabled, sort_order, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, 1, ?, ?, ?, ?)",
            array($values['name'], $values['description'], $values['length_minutes'], $values['buffer_before'], $values['buffer_after'], $values['price'], $values['enabled'], $values['sort_order'], (int) $now, (int) $now))
            && (($id = (int) mysqli_insert_id(db::$con)) > 0) && $deposit($id, $values) && $own_hours($id, $values) && $place($id, $values) && $written;
    }

    return $written;
}

/**
 * The services a save made, renamed, described anew or opened or closed.
 * Pure.
 *
 * @param array $before service id => booking_services row
 * @param array $after  the same, read again after the save
 * @return int[]
 */
function pg_booking_settings_services_changed(array $before, array $after)
{
    $changed = array();

    foreach ($after as $id => $row) {
        foreach (array('name', 'description', 'enabled') as $column) {
            if (!isset($before[$id]) || ((string) $before[$id][$column] !== (string) $row[$column])) {
                $changed[] = (int) $id;
                break;
            }
        }
    }

    return $changed;
}

/**
 * Write the staff posted by the Staff card, by user id, and add the user
 * picked to be added with the weekly hours the add drawer showed and every
 * enabled service.
 *
 * @param array $rows     user id => array(service_ids, hours, exceptions, enabled)
 * @param int   $add      user id to add, 0 for none
 * @param int[] $services enabled service ids, for the new staff member
 * @param int   $now
 * @param array $hours    the new staff member's weekly hours, as pg_booking_hours_clean()
 * @return bool false when a write failed
 */
function pg_booking_settings_save_staff($rows, $add, $services, $now, $hours = array())
{
    $written = true;

    foreach ($rows as $user_id => $values) {
        $written = db_q("UPDATE booking_staff SET service_ids = ?, hours = ?, exceptions = ?, enabled = ?, updated_at = ? WHERE user_id = ?",
            array(json_encode($values['service_ids']), json_encode((object) $values['hours']), json_encode((object) $values['exceptions']), $values['enabled'], (int) $now, (int) $user_id)) && $written;
    }

    if ((int) $add > 0) {
        $written = db_q("INSERT IGNORE INTO booking_staff (user_id, service_ids, hours, exceptions, enabled, created_at, updated_at) VALUES (?, ?, ?, '{}', 1, ?, ?)",
            array((int) $add, json_encode(array_values(array_map('intval', $services))), json_encode((object) $hours), (int) $now, (int) $now)) && $written;
    }

    return $written;
}

/**
 * Each panel user's own working days from Team and working hours
 * (ws_profiles.workdays, Monday as bit 0); a user without a row, or with 0
 * (the company's week), is left out. Empty before the Workspace tables.
 *
 * @param int[] $user_ids
 * @return array user id => mask
 */
function pg_booking_settings_own_workdays($user_ids)
{
    $ids = array_values(array_filter(array_map('intval', (array) $user_ids)));

    if (!$ids || !pg_schema_has('ws_profiles', 'workdays')) {
        return array();
    }

    $days = array();

    foreach ((array) db_items("SELECT user_id, workdays FROM ws_profiles WHERE workdays > 0 AND user_id IN (" . implode(',', $ids) . ")") as $row) {
        $days[(int) $row['user_id']] = (int) $row['workdays'];
    }

    return $days;
}

/**
 * The company's working week (Workspace Settings > Defaults), 0 when the
 * Workspace's calendar is not loaded.
 *
 * @return int
 */
function pg_booking_settings_workweek()
{
    if (!function_exists('ws_workweek') && is_file(PG_FUNCTIONS_DIR . '/includes/workspace/workdays.php') && defined('WS_WORKDAYS')) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/workdays.php');
    }

    return function_exists('ws_workweek') ? (int) ws_workweek() : 0;
}

/**
 * The Messages row of Settings > Bookings: which booking mails and texts go,
 * when and to whom. A mail goes for an event while a campaign profile with
 * its action is switched on; a text while its SMS event is switched on. Both
 * are set on their own screens; this row only shows them and writes nothing.
 * An event is said to go out as it happens only by a profile that sends at
 * once to every customer; any other profile gets a line of its own. Every
 * event is named, on or not.
 *
 * @param array[]  $mail_profiles  the switched-on campaign profiles: action,
 *                                 schedule_length, schedule_unit,
 *                                 schedule_time, purpose
 * @param string[] $sms_events     the switched-on SMS events
 * @param int[]    $reminder_hours the policy's reminder_hours
 * @param string[] $first          the actions whose profile the first such
 *                                 booking makes (pg_booking_mail_profile_due())
 * @param string[] $flows          the actions a live flow mails instead
 * @return array rows (mails, texts: name, lines of text and late), line (the
 *               folded row's), warning (reminders set but nothing sends one),
 *               meta
 */
function pg_booking_settings_messages($mail_profiles, $sms_events, $reminder_hours, $first = array(), $flows = array())
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/campaign_profile_start.php');

    // In the order the profile form lists them (pg_booking_mail_actions()).
    $phrases = array(
        'booking_confirmed'   => lang('when confirmed'),
        'booking_reminder'    => lang('as a reminder'),
        'booking_rescheduled' => lang('when moved'),
        'booking_cancelled'   => lang('when cancelled'),
    );
    $names = array(
        'booking_confirmed'   => lang('Booking Confirmed'),
        'booking_reminder'    => lang('Booking Reminder'),
        'booking_rescheduled' => lang('Booking Rescheduled'),
        'booking_cancelled'   => lang('Booking Cancelled'),
    );

    // With Reminders left empty no reminder goes, whatever is switched on.
    $reminding = count((array) $reminder_hours) > 0;

    $list = function ($actions) use ($phrases) {
        $parts = array_values(array_intersect_key($phrases, array_flip($actions)));
        $last = array_pop($parts);

        return $parts ? lang(array('string' => '{var:1} and {var:2}', 'vars' => array(implode(', ', $parts), $last))) : $last;
    };

    // $on: the events that go at once; $apart: the lines of those that go
    // otherwise; $all: the events of both.
    $lines = function ($on, $apart, $all) use ($phrases, $reminding, $list) {
        if (!$reminding) {
            $on = array_diff($on, array('booking_reminder'));
            $all = array_diff($all, array('booking_reminder'));
        }

        $unsent = array_diff(array_keys($phrases), $all);

        if ($on) {
            array_unshift($apart, array('text' => lang(array('string' => 'Goes out {var:1}', 'vars' => $list($on))), 'late' => false));
        }

        if ($unsent) {
            $apart[] = array('text' => lang(array('string' => 'Nothing goes out {var:1}', 'vars' => $list($unsent))), 'late' => false);
        }

        return $apart;
    };

    $at_once = array();
    $mails = array();
    $apart = array();

    foreach (array_keys($phrases) as $action) {
        foreach ((array) $mail_profiles as $profile) {
            if ((string) $profile['action'] !== $action) {
                continue;
            }

            $mails[$action] = $action;

            if (pg_campaign_profile_at_once($profile) && ((string) $profile['purpose'] === 'transactional')) {
                $at_once[$action] = $action;
                continue;
            }

            if (($action === 'booking_reminder') && !$reminding) {
                continue;
            }

            $text = $names[$action] . ': ' . pg_campaign_profile_when_and_whom($profile);
            $apart[$text] = array('text' => $text, 'late' => false);

            $late = ($action === 'booking_reminder') ? pg_campaign_profile_reminders_late($profile, $reminder_hours) : array();

            if ($late) {
                $text = lang(array('string' => 'With this delay the reminder for {var:1} hours before arrives as the booking starts, or later.', 'vars' => array(implode(', ', $late))));
                $apart[$text] = array('text' => $text, 'late' => true);
            }
        }
    }

    // An event with a profile of its own needs neither.
    $first = array_values(array_diff($first, $mails));
    $flows = array_values(array_diff($flows, $mails, $first));

    if ($first) {
        $apart[] = array('text' => lang(array('string' => 'Goes out {var:1}: its e-mail is made with the first one', 'vars' => $list($first))), 'late' => false);
    }

    if ($flows) {
        $apart[] = array('text' => lang(array('string' => 'A Workspace flow writes {var:1}', 'vars' => $list($flows))), 'late' => false);
    }

    $mails = array_merge(array_values($mails), $first, $flows);
    $texts = array_values(array_intersect(array_keys($phrases), array_map('strval', (array) $sms_events)));
    $warning = (count((array) $reminder_hours) > 0)
        && !in_array('booking_reminder', $mails, true) && !in_array('booking_reminder', $texts, true);

    return array(
        'rows'    => array(
            'mails' => array('name' => lang('Mails'), 'lines' => $lines(array_values($at_once), array_values($apart), $mails)),
            'texts' => array('name' => lang('Text messages'), 'lines' => $lines($texts, array(), $texts)),
        ),
        'line'    => lang(array('string' => '{var:1} of {var:2} mails · {var:3} of {var:2} texts', 'vars' => array(count($mails), count($phrases), count($texts)))),
        'warning' => $warning,
        'meta'    => $warning
            ? lang('No reminder mail or text is switched on: Reminders send nothing.')
            : lang('Each is set where Change leads; this row only shows it.'),
    );
}
