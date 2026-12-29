<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The walk-in queue's places and desks as staff set them up (Calendars ›
 * Queue, view_queue_places.php and edit_queue_place.php): a place's
 * services, hours, ways to take a number, notices, order rules and keep
 * period read from the Set-up form and cleaned, what keeps a place from
 * opening, and the reads and writes of waiting_places and waiting_desks.
 * The cleaning and the checks are pure; the rest needs pg_waiting_ready().
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/** Services a place may have: one Latin letter each. */
const PG_WAITING_SERVICES_MAX = 26;

/** Priority groups a place may have. */
const PG_WAITING_PRIORITY_MAX = 10;

/**
 * A place's settings before anything is set. Pure.
 *
 * @return array
 */
function pg_waiting_place_defaults()
{
    return array(
        'cap'              => 0,
        'closed_text'      => '',
        'ways'             => array('qr' => 1, 'site' => 1, 'kiosk' => 0),
        'party_size'       => 0,
        'notices'          => array('sms' => 1, 'whatsapp' => 0, 'email' => 1, 'ahead' => 3, 'texts' => array('taken' => '', 'ahead' => '', 'called' => '')),
        'priority'         => array(),
        'booking_staff'    => array(),
        'grace_minutes'    => 10,
        'not_here_minutes' => 3,
        'move_back'        => 0,
        'staff'            => array(),
        'keep_days'        => PG_WAITING_KEEP_DAYS,
        'key_top'          => array('s' => 0, 'p' => 0),
    );
}

/**
 * A whole number within its bounds; the fallback for anything not a number.
 * Pure.
 *
 * @param mixed $value
 * @param int   $min
 * @param int   $max
 * @param int   $fallback
 * @return int
 */
function pg_waiting_int($value, $min, $max, $fallback)
{
    if (!is_scalar($value) || (preg_match('/^\s*\d+\s*$/', (string) $value) !== 1)) {
        return (int) $fallback;
    }

    return max((int) $min, min((int) $max, (int) $value));
}

/**
 * A text trimmed and cut to its length; '' for anything not a text. Pure.
 *
 * @param mixed $value
 * @param int   $length
 * @return string
 */
function pg_waiting_text($value, $length)
{
    return is_scalar($value) ? mb_substr(trim((string) $value), 0, (int) $length) : '';
}

/**
 * A list of keyed rows (services, priority groups) cleaned: a row keeps its
 * key when it has the prefix and is not taken yet, else gets the next free
 * one, so a key named by numbers already taken never moves to another row.
 * Rows without a name are dropped. A new key is above $floor too, the
 * highest number given before, so a removed row's key is never given to
 * another row. Pure.
 *
 * @param mixed  $rows   list of array(key, name, …)
 * @param string $prefix 's' for services, 'p' for priority groups
 * @param int    $max    rows kept at most
 * @param int    $length a name's length at most
 * @param int    $floor  the highest key number given before
 * @return array list of array(key, name) plus the row's other fields
 */
function pg_waiting_keyed_rows($rows, $prefix, $max, $length, $floor = 0)
{
    $rows = is_array($rows) ? array_values($rows) : array();
    $kept = array();
    $taken = array();
    $top = max(0, (int) $floor);

    foreach ($rows as $row) {
        $key = (is_array($row) && isset($row['key'])) ? (string) $row['key'] : '';

        if (preg_match('/^' . $prefix . '(\d{1,5})$/', $key, $match) === 1) {
            $top = max($top, (int) $match[1]);
        }
    }

    foreach ($rows as $row) {
        $name = is_array($row) ? pg_waiting_text($row['name'] ?? '', $length) : '';

        if (($name === '') || (count($kept) >= $max)) {
            continue;
        }

        $key = (string) ($row['key'] ?? '');

        if ((preg_match('/^' . $prefix . '\d{1,5}$/', $key) !== 1) || isset($taken[$key])) {
            $key = $prefix . (++$top);
        }

        $taken[$key] = true;
        $kept[] = array('key' => $key, 'name' => $name) + $row;
    }

    return $kept;
}

/**
 * The highest key number among keyed rows of a prefix: 3 for s1 and s3, 0
 * for none. Pure.
 *
 * @param mixed  $rows
 * @param string $prefix
 * @return int
 */
function pg_waiting_key_top($rows, $prefix)
{
    $top = 0;

    foreach ((is_array($rows) ? $rows : array()) as $row) {
        if (is_array($row) && isset($row['key']) && is_scalar($row['key']) && (preg_match('/^' . $prefix . '(\d{1,5})$/', (string) $row['key'], $match) === 1)) {
            $top = max($top, (int) $match[1]);
        }
    }

    return $top;
}

/**
 * A place's services cleaned: key, name, letter (one Latin capital) and the
 * minutes the estimate starts with (1 to 240, 10 when not given). Pure.
 *
 * @param mixed $services JSON text or list
 * @param int   $floor    the highest service key number given before
 * @return array list of array(key, name, letter, minutes)
 */
function pg_waiting_services_clean($services, $floor = 0)
{
    if (is_string($services)) {
        $services = json_decode($services, true);
    }

    $clean = array();

    foreach (pg_waiting_keyed_rows($services, 's', PG_WAITING_SERVICES_MAX, 60, $floor) as $service) {
        $clean[] = array(
            'key'     => $service['key'],
            'name'    => $service['name'],
            'letter'  => pg_waiting_letter_clean($service['letter'] ?? ''),
            'minutes' => pg_waiting_int($service['minutes'] ?? '', 1, 240, 10),
        );
    }

    return $clean;
}

/**
 * The first letter no service of the list has, 'A' to 'Z'; '' when all are
 * taken. Pure.
 *
 * @param array $services
 * @return string
 */
function pg_waiting_free_letter($services)
{
    $taken = array();

    foreach ((array) $services as $service) {
        $taken[(string) ($service['letter'] ?? '')] = true;
    }

    foreach (range('A', 'Z') as $letter) {
        if (!isset($taken[$letter])) {
            return $letter;
        }
    }

    return '';
}

/**
 * A place's settings cleaned onto the defaults: every value within its
 * bounds, the staff list kept as stored. Pure.
 *
 * @param mixed $settings JSON text or array
 * @return array
 */
function pg_waiting_place_settings($settings)
{
    if (is_string($settings)) {
        $settings = json_decode($settings, true);
    }

    $in = is_array($settings) ? $settings : array();
    $out = pg_waiting_place_defaults();
    $flag = function ($value) {
        return empty($value) ? 0 : 1;
    };

    $out['cap'] = pg_waiting_int($in['cap'] ?? '', 0, 9999, 0);
    $out['closed_text'] = pg_waiting_text($in['closed_text'] ?? '', 500);
    $out['party_size'] = $flag($in['party_size'] ?? 0);

    foreach ($out['ways'] as $way => $on) {
        $out['ways'][$way] = isset($in['ways'][$way]) ? $flag($in['ways'][$way]) : $on;
    }

    $notices = (isset($in['notices']) && is_array($in['notices'])) ? $in['notices'] : array();

    foreach (array('sms', 'whatsapp', 'email') as $channel) {
        $out['notices'][$channel] = isset($notices[$channel]) ? $flag($notices[$channel]) : $out['notices'][$channel];
    }

    $out['notices']['ahead'] = pg_waiting_int($notices['ahead'] ?? '', 1, 20, 3);

    foreach (array_keys($out['notices']['texts']) as $text) {
        $out['notices']['texts'][$text] = pg_waiting_text($notices['texts'][$text] ?? '', 500);
    }

    // The highest keys ever given, so a removed service's or group's key
    // never names another one: numbers keep the key they were taken with.
    $tops = (isset($in['key_top']) && is_array($in['key_top'])) ? $in['key_top'] : array();
    $out['key_top']['s'] = pg_waiting_int($tops['s'] ?? '', 0, 99999, 0);
    $out['key_top']['p'] = pg_waiting_int($tops['p'] ?? '', 0, 99999, 0);
    $out['priority'] = array_map(function ($group) {
        return array('key' => $group['key'], 'name' => $group['name']);
    }, pg_waiting_keyed_rows($in['priority'] ?? array(), 'p', PG_WAITING_PRIORITY_MAX, 60, $out['key_top']['p']));
    $out['key_top']['p'] = max($out['key_top']['p'], pg_waiting_key_top($out['priority'], 'p'));
    $out['booking_staff'] = array_values(array_unique(array_filter(array_map('intval', (array) ($in['booking_staff'] ?? array())))));
    $out['grace_minutes'] = pg_waiting_int($in['grace_minutes'] ?? '', 0, 60, 10);
    $out['not_here_minutes'] = pg_waiting_int($in['not_here_minutes'] ?? '', 1, 60, 3);
    $out['move_back'] = $flag($in['move_back'] ?? 0);
    $out['staff'] = (isset($in['staff']) && is_array($in['staff'])) ? $in['staff'] : array();
    $out['keep_days'] = pg_waiting_keep_days($in);

    return $out;
}

/**
 * A place read from the Set-up form: name, address, services, hours and
 * exceptions (the bookings' grid and rows, booking_settings.php) and the
 * settings, with the errors that keep it from being saved. Pure.
 *
 * @param array  $post  the form's fields
 * @param array  $place the stored place (its staff list is kept)
 * @param string $today 'YYYY-MM-DD' in the site's zone
 * @return array place => array(name, address, services, hours, exceptions, settings), errors => list of texts,
 *               wrong => the Set-up rows they are about (services, hours)
 */
function pg_waiting_place_input($post, $place, $today)
{
    $post = is_array($post) ? $post : array();
    $errors = array();
    $column = function ($name, $index) use ($post) {
        return (isset($post[$name][$index]) && is_scalar($post[$name][$index])) ? (string) $post[$name][$index] : '';
    };

    $services = array();

    foreach (array_keys(is_array($post['service_name'] ?? null) ? $post['service_name'] : array()) as $i) {
        $services[] = array('key' => $column('service_key', $i), 'name' => $column('service_name', $i), 'letter' => $column('service_letter', $i), 'minutes' => $column('service_minutes', $i));
    }

    // The keys given before: the stored rows' and the highest kept, so a
    // row removed in this save or an earlier one never lends its key.
    $stored = pg_waiting_place_settings($place['settings'] ?? null);
    $service_top = max($stored['key_top']['s'], pg_waiting_key_top($place['services'] ?? array(), 's'));
    $services = pg_waiting_services_clean($services, $service_top);
    $letters = array();

    foreach ($services as $service) {
        if ($service['letter'] === '') {
            $errors[] = lang(array('string' => 'Give "{var:1}" a letter from A to Z.', 'vars' => array($service['name'])));
        } elseif (isset($letters[$service['letter']])) {
            $errors[] = lang(array('string' => 'Two services have the letter {var:1}: each needs its own.', 'vars' => array($service['letter'])));
        }

        $letters[$service['letter']] = true;
    }

    $services_wrong = (bool) $errors;
    $hours = pg_booking_settings_hours_from_fields($post['hours'] ?? array());
    $exceptions = pg_booking_settings_exceptions_from_rows($post['x_from'] ?? array(), $post['x_to'] ?? array(), $post['x_open'] ?? array(), $post['x_close'] ?? array(), $today);

    if ($hours['bad']) {
        $errors[] = lang('An hour of the week is not a time, or it ends before it starts.');
    }

    if ($exceptions['bad']) {
        $errors[] = lang('A row of days off has a wrong day or hour.');
    }

    // A row longer than a year is refused, not cut at a year without a word.
    if ($exceptions['long']) {
        $errors[] = lang('A row of days off covers a year at most: split a longer one into rows of up to a year.');
    }

    $priority = array();

    foreach (array_keys(is_array($post['priority_name'] ?? null) ? $post['priority_name'] : array()) as $i) {
        $priority[] = array('key' => $column('priority_key', $i), 'name' => $column('priority_name', $i));
    }

    $settings = pg_waiting_place_settings(array(
        'cap'              => ($post['cap'] ?? '') === '' ? 0 : $post['cap'],
        'closed_text'      => $post['closed_text'] ?? '',
        'ways'             => array('qr' => !empty($post['way_qr']), 'site' => !empty($post['way_site']), 'kiosk' => !empty($post['way_kiosk'])),
        'party_size'       => !empty($post['party_size']),
        'notices'          => array(
            'sms'      => !empty($post['notice_sms']),
            'whatsapp' => !empty($post['notice_whatsapp']),
            'email'    => !empty($post['notice_email']),
            'ahead'    => $post['notice_ahead'] ?? '',
            'texts'    => is_array($post['notice_text'] ?? null) ? $post['notice_text'] : array(),
        ),
        'priority'         => $priority,
        'booking_staff'    => $post['booking_staff'] ?? array(),
        'grace_minutes'    => $post['grace_minutes'] ?? '',
        'not_here_minutes' => $post['not_here_minutes'] ?? '',
        'move_back'        => !empty($post['move_back']),
        'staff'            => $stored['staff'],
        'keep_days'        => $post['keep_days'] ?? '',
        'key_top'          => array('s' => max($service_top, pg_waiting_key_top($services, 's')), 'p' => $stored['key_top']['p']),
    ));

    $name = pg_waiting_text($post['name'] ?? '', 150);

    if ($name === '') {
        $errors[] = lang('Give the place a name.');
    }

    return array(
        'place'  => array(
            'name'       => $name,
            'address'    => pg_waiting_text($post['address'] ?? '', 255),
            'services'   => $services,
            'hours'      => $hours['hours'],
            'exceptions' => $exceptions['exceptions'],
            'settings'   => $settings,
        ),
        'errors' => $errors,
        'wrong'  => array_keys(array_filter(array('services' => $services_wrong, 'hours' => $hours['bad'] || $exceptions['bad'] || $exceptions['long']))),
    );
}

/**
 * The Set-up form's hours and days off as typed, for drawing them again after
 * a refused save: the read values leave out the wrong ones the error is about.
 *
 * @param array $post
 * @return array {week: day 1-7 => four boxes, rows: list of {from, to, open, close}}
 */
function pg_waiting_place_typed_hours($post)
{
    $box = function ($list, $key) {
        return is_array($list) ? pg_waiting_text($list[$key] ?? '', 10) : '';
    };
    $week = array();
    $rows = array();

    for ($day = 1; $day <= 7; $day++) {
        for ($position = 0; $position < 4; $position++) {
            $week[$day][] = $box($post['hours'] ?? null, pg_booking_settings_box_key($day, $position));
        }
    }

    foreach (array_keys(is_array($post['x_from'] ?? null) ? $post['x_from'] : array()) as $index) {
        $row = array();

        foreach (array('from', 'to', 'open', 'close') as $part) {
            $row[$part] = $box($post['x_' . $part] ?? null, $index);
        }

        if (implode('', $row) !== '') {
            $rows[] = $row;
        }
    }

    return array('week' => $week, 'rows' => $rows);
}

/**
 * What keeps a place from opening, in the order Set-up shows it: services
 * (none), hours (none in the week), ways (no way to take a number), desks
 * (no desk serves one of the place's present services: desks left serving
 * only removed services call nobody). Pure.
 *
 * @param array $place services, hours, settings as cleaned
 * @param array $desks the place's desks, each with its service keys
 * @return string[]
 */
function pg_waiting_place_missing($place, $desks)
{
    $missing = array();
    $settings = pg_waiting_place_settings($place['settings'] ?? null);

    if (!pg_waiting_services_clean($place['services'] ?? array())) {
        $missing[] = 'services';
    }

    if (!pg_booking_hours_clean($place['hours'] ?? array())) {
        $missing[] = 'hours';
    }

    if (!array_filter($settings['ways'])) {
        $missing[] = 'ways';
    }

    $services = pg_waiting_services_clean($place['services'] ?? array());

    if (!$desks || ($services && (count(pg_waiting_services_uncovered($services, $desks)) === count($services)))) {
        $missing[] = 'desks';
    }

    return $missing;
}

/**
 * The place's services no desk serves: their numbers are taken but never
 * called, as with a service added after the desks. Pure.
 *
 * @param array $services the place's services
 * @param array $desks    the place's desks, each with its service keys
 * @return array the services, in the place's order
 */
function pg_waiting_services_uncovered($services, $desks)
{
    $served = array();

    foreach ((array) $desks as $desk) {
        foreach ((array) ($desk['services'] ?? array()) as $key) {
            $served[(string) $key] = true;
        }
    }

    return array_values(array_filter((array) $services, function ($service) use ($served) {
        return !isset($served[(string) ($service['key'] ?? '')]);
    }));
}

/**
 * A desk read from its drawer: a name and the place's services it serves
 * (at least one). Pure.
 *
 * @param array $post
 * @param array $services the place's services
 * @return array name, services (keys), error ('' when it may be added)
 */
function pg_waiting_desk_input($post, $services)
{
    $known = array_column((array) $services, 'key');
    $chosen = array_values(array_intersect($known, array_map('strval', (array) ($post['desk_services'] ?? array()))));
    $name = pg_waiting_text($post['desk_name'] ?? '', 100);
    $error = '';

    if ($name === '') {
        $error = lang('Give the desk a name.');
    } elseif (!$chosen) {
        $error = lang('Choose the services the desk serves.');
    }

    return array('name' => $name, 'services' => $chosen, 'error' => $error);
}

/**
 * What the desk's drawer shows: what a refused add or edit left in the form,
 * else the desk edited, else an empty name and every service.
 *
 * @param string|null $name     the name left in the form, null without a refusal
 * @param array|null  $chosen   the service keys left in the form
 * @param array       $services the place's services
 * @param array|null  $desk     the desk edited, null for a new one
 * @return array {name, services}
 */
function pg_waiting_desk_shown($name, $chosen, $services, $desk)
{
    if ($name !== null) {
        return array('name' => (string) $name, 'services' => (array) $chosen);
    }

    return ($desk === null)
        ? array('name' => '', 'services' => array_column((array) $services, 'key'))
        : array('name' => $desk['name'], 'services' => $desk['services']);
}

/**
 * The "Add a number" drawer's boxes as typed, for drawing them again after a
 * refusal: pg_waiting_join_input() empties a phone it cannot read.
 *
 * @param array $post
 * @return array field name => text, '' when not posted
 */
function pg_waiting_number_typed($post)
{
    $typed = array();

    foreach (array('service' => 10, 'party_size' => 5, 'name' => 100, 'phone' => 40, 'email' => 190, 'priority' => 10, 'booking' => 1) as $field => $length) {
        $typed[$field] = pg_waiting_text($post[$field] ?? '', $length);
    }

    return $typed;
}

/**
 * The public number page of a place (queue.php); the QR poster's link
 * carries from=qr, so a number taken through it is known as such. The
 * address is printed and leaves the request, so it is built on the
 * configured host (HOSTNAME_SETTING), never on the Host header the panel
 * happened to be opened with.
 *
 * @param int    $place_id
 * @param string $from     'qr' for the poster, '' for the site
 * @return string
 */
function pg_waiting_place_url($place_id, $from = '')
{
    return URL_SCHEME . HOSTNAME_SETTING . PATH . SOFTWARE_DIRECTORY . '/queue.php?place=' . (int) $place_id . (($from === 'qr') ? '&from=qr' : '');
}

/**
 * A place's tabs, the same strip on each of its screens: Set-up and Desks
 * (edit_queue_place.php), Today (queue_desk.php), Report (queue_report.php).
 *
 * @param int    $place_id
 * @param string $active setup, desks, today or report
 * @param int    $desks  the place's desks, counted on the Desks tab
 * @return string HTML
 */
function pg_waiting_place_tabs($place_id, $active, $desks)
{
    $id = (int) $place_id;
    $tabs = array(
        'setup'  => array('edit_queue_place.php?id=' . $id, lang('Set-up')),
        'desks'  => array('edit_queue_place.php?id=' . $id . '&view=desks', (lang(array('string' => 'Desks (of a queue)', 'if_known' => true)) ?? lang('Desks'))),
        'today'  => array('queue_desk.php?place=' . $id, lang('Today')),
        'report' => array('queue_report.php?place=' . $id, lang('Report')),
    );
    $html = '';

    foreach ($tabs as $key => $tab) {
        $html .= '<a class="pg-seg-item' . (($key === $active) ? ' is-active" aria-current="page' : '') . '" href="' . h($tab[0]) . '">' . h($tab[1])
            . (($key === 'desks') ? ' <span class="pg-seg-count">' . (int) $desks . '</span>' : '') . '</a>';
    }

    return '<span class="pg-seg" role="group" aria-label="' . h(lang('Place')) . '">' . $html . '</span>';
}

/**
 * A place's state as its pill, in the same words on every screen: Open
 * (teal), Paused (amber), Closed (grey).
 *
 * @param string $status
 * @return string HTML
 */
function pg_waiting_place_pill($status)
{
    $pills = array(
        'open'   => array(lang('Open'), 'pg-tone-teal'),
        'paused' => array(lang('Paused'), 'pg-tone-amber'),
        'closed' => array(lang('Closed'), 'pg-tone-gray'),
    );
    $pill = $pills[$status] ?? $pills['closed'];

    return '<span class="pg-pill ' . $pill[1] . '">' . h($pill[0]) . '</span>';
}

/**
 * The day a place is on now, as a number's day: the day its opening began
 * (pg_waiting_day()), so a place open past midnight stays on that evening until
 * its next opening. Pure but for the zone.
 *
 * @param array    $place hours, exceptions
 * @param int|null $now
 * @return int YYYYMMDD
 */
function pg_waiting_place_day($place, $now = null)
{
    return pg_waiting_day($place['hours'] ?? array(), $place['exceptions'] ?? array(), ($now === null) ? time() : (int) $now, new DateTimeZone(date_default_timezone_get()));
}

/**
 * The days whose people are in a place's queue now (pg_waiting_queue_days()):
 * its day first, and the days before it at a place that did not close since.
 * Whoever reads who waits or is called asks this; a count of the day's numbers
 * asks pg_waiting_place_day(). Pure but for the zone.
 *
 * @param array    $place hours, exceptions
 * @param int|null $now
 * @return int[] YYYYMMDD
 */
function pg_waiting_place_queue_days($place, $now = null)
{
    return pg_waiting_queue_days($place['hours'] ?? array(), $place['exceptions'] ?? array(), ($now === null) ? time() : (int) $now, new DateTimeZone(date_default_timezone_get()));
}

/**
 * A stored place row decoded: services, hours and exceptions cleaned, the
 * settings onto their defaults.
 *
 * @param array $row
 * @return array
 */
function pg_waiting_place_decode($row)
{
    return array(
        'id'         => (int) $row['id'],
        'name'       => (string) $row['name'],
        'address'    => (string) $row['address'],
        'status'     => in_array($row['status'], array('open', 'paused'), true) ? $row['status'] : 'closed',
        'services'   => pg_waiting_services_clean($row['services']),
        'hours'      => pg_booking_hours_clean($row['hours']),
        'exceptions' => pg_booking_exceptions_clean($row['exceptions']),
        'settings'   => pg_waiting_place_settings($row['settings']),
    );
}

/**
 * One place, null when there is none of the id.
 *
 * @param int $id
 * @return array|null
 */
function pg_waiting_place_get($id)
{
    $row = db_item("SELECT * FROM waiting_places WHERE id = '" . (int) $id . "'");

    return $row ? pg_waiting_place_decode($row) : null;
}

/**
 * Every place for the list, with its desks open and all and the numbers
 * waiting and taken today, each place on its own day. Who waits since before
 * midnight at a place that does not close is waiting, not taken today.
 *
 * @return array list of places with day, desks_open, desks, waiting, today
 */
function pg_waiting_place_list()
{
    $now = time();
    $places = array();
    $desks = array();
    $tickets = array();
    $queue_days = array();

    foreach (db_items("SELECT * FROM waiting_places ORDER BY name, id") as $row) {
        $place = pg_waiting_place_decode($row);
        $place['day'] = pg_waiting_place_day($place, $now);
        $queue_days[$place['id']] = pg_waiting_place_queue_days($place, $now);
        $places[] = $place;
    }

    if (!$places) {
        return array();
    }

    foreach (db_items("SELECT place_id, COUNT(*) AS desks, SUM(state = 'open') AS open FROM waiting_desks GROUP BY place_id") as $row) {
        $desks[(int) $row['place_id']] = array((int) $row['desks'], (int) $row['open']);
    }

    foreach (db_items("SELECT place_id, day, COUNT(*) AS today, SUM(state = 'waiting') AS waiting FROM waiting_tickets WHERE day IN (" . implode(', ', array_unique(array_merge(...array_values($queue_days)))) . ") GROUP BY place_id, day") as $row) {
        $tickets[(int) $row['place_id']][(int) $row['day']] = array((int) $row['today'], (int) $row['waiting']);
    }

    foreach ($places as $index => $place) {
        $places[$index]['desks'] = $desks[$place['id']][0] ?? 0;
        $places[$index]['desks_open'] = $desks[$place['id']][1] ?? 0;
        $places[$index]['today'] = $tickets[$place['id']][$place['day']][0] ?? 0;
        $places[$index]['waiting'] = array_sum(array_column(array_intersect_key($tickets[$place['id']] ?? array(), array_flip($queue_days[$place['id']])), 1));
    }

    return $places;
}

/**
 * A new place, closed, with its name and first service (letter A) and the
 * default settings; its priority groups start as the three usual ones.
 *
 * @param string $name
 * @param string $service the first service's name
 * @param int    $user_id
 * @return int the new place's id, 0 when it was not written
 */
function pg_waiting_place_create($name, $service, $user_id)
{
    $settings = pg_waiting_place_defaults();
    $settings['priority'] = array(
        array('key' => 'p1', 'name' => lang('Elderly')),
        array('key' => 'p2', 'name' => lang('Disabled person')),
        array('key' => 'p3', 'name' => lang('Pregnant')),
    );
    $settings['key_top'] = array('s' => 1, 'p' => 3);
    $services = array(array('key' => 's1', 'name' => $service, 'letter' => 'A', 'minutes' => 10));
    $now = time();

    $written = db_q("INSERT INTO waiting_places (name, status, services, hours, exceptions, settings, created_by, created_at, updated_at) VALUES (?, 'closed', ?, '{}', '{}', ?, ?, ?, ?)",
        array($name, json_encode($services, JSON_UNESCAPED_UNICODE), json_encode($settings, JSON_UNESCAPED_UNICODE), (int) $user_id, $now, $now));

    return ($written === false) ? 0 : (int) mysqli_insert_id(db::$con);
}

/**
 * A place's Set-up written: as pg_waiting_place_input() read it.
 *
 * @param int   $id
 * @param array $values name, address, services, hours, exceptions, settings
 * @return bool
 */
function pg_waiting_place_save($id, $values)
{
    return db_q("UPDATE waiting_places SET name = ?, address = ?, services = ?, hours = ?, exceptions = ?, settings = ?, updated_at = ? WHERE id = ?", array(
        $values['name'],
        $values['address'],
        json_encode($values['services'], JSON_UNESCAPED_UNICODE),
        json_encode((object) $values['hours']),
        json_encode((object) $values['exceptions']),
        json_encode($values['settings'], JSON_UNESCAPED_UNICODE),
        time(),
        (int) $id,
    )) !== false;
}

/**
 * A place opened or closed.
 *
 * @param int    $id
 * @param string $status 'open' or 'closed'
 * @return bool
 */
function pg_waiting_place_set_status($id, $status)
{
    return db_q("UPDATE waiting_places SET status = ?, updated_at = ? WHERE id = ?", array(($status === 'open') ? 'open' : 'closed', time(), (int) $id)) !== false;
}

/**
 * A place and its desks deleted, only while no number was taken there
 * today and nobody is in its queue. Its earlier numbers stay for the report and are cleared at the
 * default keep period.
 *
 * @param int $id
 * @return bool false when a number was taken today or nothing was deleted
 */
function pg_waiting_place_delete($id)
{
    $place = pg_waiting_place_get($id);

    if ($place && ((int) db_value("SELECT COUNT(*) FROM waiting_tickets WHERE place_id = '" . (int) $id . "' AND " . pg_waiting_queue_days_sql(pg_waiting_place_queue_days($place))) > 0)) {
        return false;
    }

    if (db_q("DELETE FROM waiting_places WHERE id = ?", array((int) $id)) === false) {
        return false;
    }

    db_q("DELETE FROM waiting_desks WHERE place_id = ?", array((int) $id));

    return true;
}

/**
 * A place's desks, by name, with the name of whoever has one open.
 *
 * @param int $place_id
 * @return array list of array(id, name, services, state, user_id, person, left)
 */
function pg_waiting_desks($place_id)
{
    $desks = array();

    $disabled = pg_user_has_disabled_at() ? 'user.user_disabled_at' : '0';

    foreach (db_items("SELECT waiting_desks.*, user.user_username, " . $disabled . " AS disabled_at, contacts.first_name, contacts.last_name, contacts.business_country
        FROM waiting_desks
        LEFT JOIN user ON user.user_id = waiting_desks.user_id
        LEFT JOIN contacts ON contacts.id = user.user_contact
        WHERE waiting_desks.place_id = '" . (int) $place_id . "'
        ORDER BY waiting_desks.name, waiting_desks.id") as $row) {
        $services = json_decode((string) $row['services'], true);
        $desks[] = array(
            'id'       => (int) $row['id'],
            'name'     => (string) $row['name'],
            'services' => is_array($services) ? array_values(array_map('strval', $services)) : array(),
            'state'    => (string) $row['state'],
            'user_id'  => (int) $row['user_id'],
            'person'   => ((int) $row['user_id'] > 0) ? pg_user_display_name($row['first_name'], $row['last_name'], $row['user_username'], $row['business_country']) : '',
            'left'     => pg_waiting_desk_left((string) $row['state'], $row['user_username'], (int) $row['disabled_at']),
        );
    }

    return $desks;
}

/**
 * Was a desk left open or paused by somebody whose account was deleted or
 * disabled since? Nobody else can close it, so the next staff member opens
 * it as a closed one, and it can be removed. Pure.
 *
 * @param string      $state
 * @param string|null $username    null when the account is gone
 * @param int         $disabled_at user.user_disabled_at, 0 for none
 * @return bool
 */
function pg_waiting_desk_left($state, $username, $disabled_at)
{
    return ($state !== 'closed') && (($username === null) || ((int) $disabled_at > 0));
}

/**
 * May a desk be opened by the next staff member: a closed one, or one its
 * person left. Pure.
 *
 * @param array $desk pg_waiting_desks() entry
 * @return bool
 */
function pg_waiting_desk_free($desk)
{
    return ($desk['state'] === 'closed') || !empty($desk['left']);
}

/**
 * Closes a desk whose person was deleted or disabled while it was open or
 * paused; any other desk is left as it is. A number still at it stays there
 * for whoever opens the desk next.
 *
 * @param int $desk_id
 */
function pg_waiting_desk_release_left($desk_id)
{
    db_q("UPDATE waiting_desks LEFT JOIN user ON user.user_id = waiting_desks.user_id
        SET waiting_desks.state = 'closed', waiting_desks.user_id = 0, waiting_desks.opened_at = 0
        WHERE waiting_desks.id = ? AND waiting_desks.state <> 'closed'
            AND (user.user_id IS NULL" . (pg_user_has_disabled_at() ? ' OR user.user_disabled_at > 0' : '') . ")", array((int) $desk_id));
}

/**
 * A desk added to a place, closed.
 *
 * @param int      $place_id
 * @param string   $name
 * @param string[] $services the service keys it serves
 * @return bool
 */
function pg_waiting_desk_add($place_id, $name, $services)
{
    $now = time();

    return db_q("INSERT INTO waiting_desks (place_id, name, services, state, created_at, updated_at) VALUES (?, ?, ?, 'closed', ?, ?)",
        array((int) $place_id, $name, json_encode(array_values($services)), $now, $now)) !== false;
}

/**
 * A desk's name and services changed, in any state: a number already called
 * to it stays its own; Call next and its Waiting list follow the new
 * services from the next request.
 *
 * @param int      $place_id
 * @param int      $desk_id
 * @param string   $name
 * @param string[] $services the service keys it serves
 * @return bool
 */
function pg_waiting_desk_save($place_id, $desk_id, $name, $services)
{
    return db_q("UPDATE waiting_desks SET name = ?, services = ?, updated_at = ? WHERE id = ? AND place_id = ?",
        array($name, json_encode(array_values($services)), time(), (int) $desk_id, (int) $place_id)) !== false;
}

/**
 * Whether a desk may be removed: only a closed one. A paused desk is still
 * someone's for their shift and may have a number called to it. Pure.
 *
 * @param string $state the desk's state
 * @return bool
 */
function pg_waiting_desk_removable($state)
{
    return $state === 'closed';
}

/**
 * A place's desk removed, only while it is closed, or left by somebody who
 * is gone with no number at it.
 *
 * @param int $place_id
 * @param int $desk_id
 * @return bool
 */
function pg_waiting_desk_remove($place_id, $desk_id)
{
    if (!db_value("SELECT id FROM waiting_tickets WHERE desk_id = '" . (int) $desk_id . "' AND state = 'called' LIMIT 1")) {
        pg_waiting_desk_release_left($desk_id);
    }

    if (db_q("DELETE FROM waiting_desks WHERE id = ? AND place_id = ? AND state = 'closed'", array((int) $desk_id, (int) $place_id)) === false) {
        return false;
    }

    return mysqli_affected_rows(db::$con) > 0;
}
