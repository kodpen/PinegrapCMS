<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The online bookings a design template sets up when it is published. A
 * template that places the booking widget carries a top-level `booking` key:
 *
 *   'booking' => array(
 *       'services' => array(
 *           array('name' => lang('Haircut'), 'minutes' => 45, 'price' => 3500),
 *       ),
 *       'staff' => array(
 *           'hours' => array(1 => array(array('09:00', '18:00')), ...),
 *       ),
 *   )
 *
 * A service whose time a room or device alone decides carries the weekly
 * hours itself and names what it needs, one resource key a need; `staff` is
 * then only for the services without hours of their own:
 *
 *   'booking' => array(
 *       'resources' => array(
 *           'studio' => array('name' => lang('Studio')),
 *           'desk'   => array('name' => lang('Desk'), 'count' => 40),
 *       ),
 *       'services' => array(
 *           array('name' => lang('Day desk'), 'minutes' => 480, 'price' => 2500,
 *               'needs' => array('desk'), 'hours' => array(1 => ...)),
 *       ),
 *   )
 *
 * Several of a resource are numbered, Desk 1 to Desk 40; a service that needs
 * them takes any one that is free. A name the site has already is numbered
 * on, never given twice (pg_booking_resource_names()).
 *
 * A price is an integer in minor units of the site's currency. The staff's
 * hours are the weekly hours of Settings > Bookings (ISO weekday 1 to 7 =>
 * ranges, pg_booking_hours_clean()). A staff member of Bookings is a panel
 * user, so the person who publishes becomes the bookable staff member,
 * offering every sample service without hours of its own in those hours; no sign-in is made for a
 * sample person.
 *
 * Publish makes the resources, the services and the staff member only while Settings >
 * Bookings has no service: a site that set its bookings up keeps them as
 * they are. One more set-up of pg_design_template_publish_setups().
 *
 * The set-up after it, 'booking_mail', gives a template that places the
 * widget the e-mails about a booking: a campaign profile for a confirmed, a
 * moved and a cancelled one and for the reminder
 * (pg_booking_mail_profile_ensure()). A site that has or had a profile of an
 * action, switched off or not, gets none for it.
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
 * Whether the template places the booking widget: one of its widgets is a
 * booking widget (config regionType booking). Pure.
 *
 * @param array $tpl a template (pg_design_template() or its file)
 * @return bool
 */
function pg_design_template_places_booking($tpl)
{
    $widgets = (is_array($tpl) && isset($tpl['widgets']) && is_array($tpl['widgets'])) ? $tpl['widgets'] : array();

    foreach ($widgets as $widget) {
        if (is_array($widget) && isset($widget['config']['regionType']) && ($widget['config']['regionType'] === 'booking')) {
            return true;
        }
    }

    return false;
}

/**
 * What is wrong with the template's `booking` key, one line per fault; empty
 * when the key is right or absent. A service needs a name, 5 to 1440
 * minutes and a price that is an integer of 0 or more (minor units), and
 * hours of its own only beside a need; weekly hours stay whole when cleaned.
 * Staff are there exactly when a service has no hours of its own. Pure.
 *
 * @param array $tpl
 * @return string[]
 */
function pg_design_template_booking_problems($tpl)
{
    if (!is_array($tpl) || !array_key_exists('booking', $tpl)) {
        return array();
    }

    $booking = $tpl['booking'];
    if (!is_array($booking)) {
        return array('booking is not a list');
    }

    // Written as kept: weekdays 1 to 7 in order, each day's ranges in order,
    // none overlapping or touching another.
    $whole = function ($hours) {
        ksort($hours);
        return pg_booking_hours_clean($hours) === $hours;
    };

    $problems = array();
    foreach (array_diff(array_keys($booking), array('resources', 'services', 'staff')) as $key) {
        $problems[] = 'unknown key ' . $key;
    }

    $resources = isset($booking['resources']) ? $booking['resources'] : array();
    if (!is_array($resources)) {
        $problems[] = 'resources is not a list of rooms and devices';
        $resources = array();
    }

    foreach ($resources as $key => $resource) {
        if (!is_array($resource) || array_diff(array_keys($resource), array('name', 'count'))) {
            $problems[] = 'resource ' . $key . ' holds keys other than name, count';
            continue;
        }
        if (!isset($resource['name']) || !is_string($resource['name']) || (trim($resource['name']) === '') || (mb_strlen($resource['name'], 'UTF-8') > 90)) {
            $problems[] = 'resource ' . $key . ' has no name of 1 to 90 characters';
        }
        if (isset($resource['count']) && (!is_int($resource['count']) || ($resource['count'] < 1) || ($resource['count'] > 100))) {
            $problems[] = 'resource ' . $key . ' count is not an integer of 1 to 100';
        }
    }

    $services = isset($booking['services']) ? $booking['services'] : null;
    if (!is_array($services) || !$services || (array_values($services) !== $services)) {
        $problems[] = 'services is not a list of services';
        $services = array();
    }

    $staffed = !$services;
    $needed = array();

    foreach ($services as $i => $service) {
        if (!is_array($service) || array_diff(array_keys($service), array('name', 'minutes', 'price', 'needs', 'hours'))) {
            $problems[] = 'service ' . $i . ' holds keys other than name, minutes, price, needs, hours';
            continue;
        }

        $needs = isset($service['needs']) ? $service['needs'] : array();
        if (!is_array($needs) || array_diff($needs, array_keys($resources)) || (array_unique($needs) !== $needs)) {
            $problems[] = 'service ' . $i . ' needs is not a list of resource keys';
            $needs = array();
        }
        $needed = array_merge($needed, $needs);

        if (!isset($service['hours'])) {
            $staffed = true;
        } elseif (!$needs) {
            $problems[] = 'service ' . $i . ' has hours of its own and needs nothing';
        } elseif (!is_array($service['hours']) || !$service['hours'] || !$whole($service['hours'])) {
            $problems[] = 'service ' . $i . ' hours change when cleaned';
        }
        if (!isset($service['name']) || !is_string($service['name']) || (trim($service['name']) === '') || (mb_strlen($service['name'], 'UTF-8') > 100)) {
            $problems[] = 'service ' . $i . ' has no name of 1 to 100 characters';
        }
        if (!isset($service['minutes']) || !is_int($service['minutes']) || ($service['minutes'] < 5) || ($service['minutes'] > 1440)) {
            $problems[] = 'service ' . $i . ' minutes is not an integer of 5 to 1440';
        }
        if (!isset($service['price']) || !is_int($service['price']) || ($service['price'] < 0)) {
            $problems[] = 'service ' . $i . ' price is not an integer of minor units';
        }
    }

    foreach (array_diff(array_keys($resources), $needed) as $key) {
        $problems[] = 'resource ' . $key . ' is needed by no service';
    }

    $staff = isset($booking['staff']) ? $booking['staff'] : null;
    $hours = (is_array($staff) && isset($staff['hours']) && is_array($staff['hours'])) ? $staff['hours'] : null;
    if (!$staffed) {
        if ($staff !== null) {
            $problems[] = 'staff take no service';
        }
    } elseif (!is_array($staff) || array_diff(array_keys($staff), array('hours')) || !$hours) {
        $problems[] = 'staff is not array(hours => weekly hours)';
    } elseif (!$whole($hours)) {
        $problems[] = 'staff hours change when cleaned';
    }

    return $problems;
}

/**
 * The template's sample bookings, cleaned: the rooms and devices, the
 * services with a name, a length, a price and what they need, and the
 * staff's weekly hours. Empty services when the key is missing or wrong. Pure.
 *
 * @param array $tpl
 * @return array resources => key => (name, count), services => list of (name,
 *               minutes, price, needs, hours), hours => weekly hours; a
 *               service's hours are empty when staff take it, the staff's
 *               when no service needs them
 */
function pg_design_template_booking($tpl)
{
    $none = array('resources' => array(), 'services' => array(), 'hours' => array());

    if (!is_array($tpl) || !isset($tpl['booking']) || pg_design_template_booking_problems($tpl)) {
        return $none;
    }

    $resources = array();
    foreach (isset($tpl['booking']['resources']) ? $tpl['booking']['resources'] : array() as $key => $resource) {
        $resources[$key] = array('name' => trim($resource['name']), 'count' => isset($resource['count']) ? $resource['count'] : 1);
    }

    $services = array();
    foreach ($tpl['booking']['services'] as $service) {
        $services[] = array(
            'name'    => trim($service['name']),
            'minutes' => (int) $service['minutes'],
            'price'   => (int) $service['price'],
            'needs'   => isset($service['needs']) ? array_values($service['needs']) : array(),
            'hours'   => isset($service['hours']) ? pg_booking_hours_clean($service['hours']) : array(),
        );
    }

    return array(
        'resources' => $resources,
        'services'  => $services,
        'hours'     => isset($tpl['booking']['staff']) ? pg_booking_hours_clean($tpl['booking']['staff']['hours']) : array(),
    );
}

/**
 * The bookings with the weekly hours the publishing person works: their own
 * when they are staff with hours already (Publish keeps those), else the
 * template's; none when no service needs staff. Pure.
 *
 * @param array $booking as pg_design_template_booking()
 * @param mixed $own     booking_staff.hours of the publisher, null when not staff
 * @return array as pg_design_template_booking()
 */
function pg_design_template_booking_staff_hours($booking, $own)
{
    $hours = ($own === null) ? array() : pg_booking_hours_clean($own);

    if ($hours && $booking['hours']) {
        $booking['hours'] = $hours;
    }

    return $booking;
}

/**
 * Whether Publish makes the template's bookings on this site now: the
 * booking tables are there (those of rooms and devices too, when it brings
 * any), the template carries services, and Settings > Bookings has none.
 *
 * @param array $tpl
 * @return bool
 */
function pg_design_template_booking_due($tpl)
{
    $booking = pg_design_template_booking($tpl);

    if (!$booking['services'] || !pg_booking_ready()) {
        return false;
    }

    if ($booking['resources']) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/booking_resources.php');

        if (!pg_booking_resources_ready() || !pg_schema_has('booking_services', 'own_hours')) {
            return false;
        }
    }

    return !db_value("SELECT 1 FROM booking_services LIMIT 1");
}

/**
 * The items of the bookings Publish makes: one a service, its length beside
 * it, then the rooms and devices, then the staff member with the days they
 * work when a service needs one. Pure but for lang().
 *
 * @param array $booking as pg_design_template_booking()
 * @return array
 */
function pg_design_template_booking_items($booking)
{
    $items = array();

    foreach ($booking['services'] as $i => $service) {
        $items[] = array(
            'setup' => 'booking',
            'key'   => 'service-' . $i,
            'icon'  => 'bi-calendar-check',
            'label' => $service['name'],
            'line'  => lang(array('string' => '{var:1} min', 'vars' => (int) $service['minutes'])),
        );
    }

    $names = array();
    foreach ($booking['resources'] as $resource) {
        $names[] = $resource['name'] . (($resource['count'] > 1) ? ' × ' . $resource['count'] : '');
    }

    if ($names) {
        $items[] = array(
            'setup' => 'booking',
            'key'   => 'resources',
            'icon'  => 'bi-door-open',
            'label' => lang('Rooms and equipment'),
            'line'  => implode(', ', $names),
        );
    }

    if ($booking['services'] && $booking['hours']) {
        $items[] = array(
            'setup' => 'booking',
            'key'   => 'staff',
            'icon'  => 'bi-person-check',
            'label' => lang('Staff: you'),
            'line'  => lang(array('string' => '{var:1} days a week', 'vars' => count($booking['hours']))),
        );
    }

    return $items;
}

/**
 * @param array      $tpl
 * @param array|null $user the publishing person: hours of their own as staff
 *                         are the ones listed, as Publish keeps them
 * @return array items
 */
function pg_design_template_booking_preview($tpl, $user = null)
{
    if (!pg_design_template_booking_due($tpl)) {
        return array();
    }

    $booking = pg_design_template_booking($tpl);

    if (!empty($user['id'])) {
        $own = db_value("SELECT hours FROM booking_staff WHERE user_id = '" . (int) $user['id'] . "'");
        $booking = pg_design_template_booking_staff_hours($booking, $own);
    }

    return pg_design_template_booking_items($booking);
}

/**
 * Makes the template's rooms and devices and its services, and the
 * publishing person the staff member of those without hours of their own,
 * with the template's weekly hours, while Settings > Bookings has no
 * service, and logs it. A person who is already staff keeps their hours
 * when they have some, and gets the new services added.
 *
 * @param array $tpl
 * @param array $user
 * @return array items made
 */
function pg_design_template_booking_run($tpl, $user)
{
    if (!pg_design_template_booking_due($tpl) || empty($user['id'])) {
        return array();
    }

    $booking = pg_design_template_booking($tpl);
    $now = time();
    $new = array();
    $resources = array();
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/booking_resource_settings.php');

    foreach ($booking['resources'] as $key => $resource) {
        $resources[$key] = pg_booking_resources_add($resource['name'], $resource['count'], $now);

        // A service that would need what is not there is not made.
        if (!$resources[$key]) {
            return array();
        }
    }

    foreach ($booking['services'] as $i => $service) {
        $new[] = array(
            'name'           => mb_substr($service['name'], 0, 100, 'UTF-8'),
            'description'    => '',
            'length_minutes' => $service['minutes'],
            'buffer_before'  => 0,
            'buffer_after'   => 0,
            'price'          => $service['price'],
            'enabled'        => 1,
            'sort_order'     => $i,
        ) + ($service['hours'] ? array('own_hours' => json_encode((object) $service['hours'])) : array());
    }

    pg_booking_settings_save_services(array(), $new, $now);
    pg_booking_settings_start();
    $ids = array_map('intval', (array) db_values("SELECT id FROM booking_services ORDER BY sort_order, id"));
    if (count($ids) !== count($booking['services'])) {
        return array();
    }

    $staffed = array();

    foreach ($booking['services'] as $i => $service) {

        if ($service['needs']) {
            pg_booking_needs_save($ids[$i], array_map(function ($key) use ($resources) {
                return $resources[$key];
            }, $service['needs']));
        }

        if (!$service['hours']) {
            $staffed[] = $ids[$i];
        }
    }

    $member = db_item("SELECT service_ids, hours FROM booking_staff WHERE user_id = '" . (int) $user['id'] . "'");
    if ($staffed && is_array($member)) {
        $own = json_decode((string) $member['service_ids'], true);
        // Hours of their own stay, and the result lists those.
        $booking = pg_design_template_booking_staff_hours($booking, $member['hours']);
        db_q("UPDATE booking_staff SET service_ids = ?, hours = ?, enabled = 1, updated_at = ? WHERE user_id = ?",
            array(json_encode(array_values(array_unique(array_merge(array_map('intval', is_array($own) ? $own : array()), $staffed)))),
                json_encode((object) $booking['hours']), $now, (int) $user['id']));
    } elseif ($staffed) {
        pg_booking_settings_save_staff(array(), (int) $user['id'], $staffed, $now, $booking['hours']);
    }

    log_activity(lang(array(
        'string' => 'publishing the design template "{var:1}" made its sample booking services: {var:2}',
        'vars'   => array(isset($tpl['name']) ? (string) $tpl['name'] : '', implode(', ', array_column($booking['services'], 'name'))))),
        isset($user['username']) ? (string) $user['username'] : '');

    return pg_design_template_booking_items($booking);
}

/**
 * The booking e-mails a site is still to be given when Publish runs: those
 * of the template's booking widget the site has no profile of.
 *
 * @param array $tpl
 * @return string[] booking actions
 */
function pg_design_template_booking_mail_due($tpl)
{
    return pg_design_template_places_booking($tpl) ? array_values(array_filter(pg_booking_mail_actions(), 'pg_booking_mail_profile_due')) : array();
}

/**
 * One item for each booking e-mail. Pure but for lang().
 *
 * @param string[] $actions
 * @return array items
 */
function pg_design_template_booking_mail_items($actions)
{
    $labels = array(
        'booking_confirmed'   => lang('Booking confirmation e-mail'),
        'booking_reminder'    => lang('Booking reminder e-mail'),
        'booking_rescheduled' => lang('Moved booking e-mail'),
        'booking_cancelled'   => lang('Cancelled booking e-mail'),
    );
    $items = array();

    foreach ($actions as $action) {
        $items[] = array(
            'setup' => 'booking_mail',
            'key'   => $action,
            'icon'  => 'bi-envelope-check',
            'label' => $labels[$action],
            'line'  => '',
        );
    }

    return $items;
}

/**
 * @param array $tpl
 * @return array items
 */
function pg_design_template_booking_mail_preview($tpl)
{
    return pg_design_template_booking_mail_items(pg_design_template_booking_mail_due($tpl));
}

/**
 * Makes the booking e-mails' profiles the site is still to be given.
 *
 * @param array $tpl
 * @param array $user
 * @return array items made
 */
function pg_design_template_booking_mail_run($tpl, $user)
{
    if (empty($user['id'])) {
        return array();
    }

    return pg_design_template_booking_mail_items(array_values(array_filter(pg_design_template_booking_mail_due($tpl), function ($action) use ($user) {
        return pg_booking_mail_profile_ensure($action, (int) $user['id']) > 0;
    })));
}
