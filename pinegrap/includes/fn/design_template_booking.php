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
 * A price is an integer in minor units of the site's currency. The staff's
 * hours are the weekly hours of Settings > Bookings (ISO weekday 1 to 7 =>
 * ranges, pg_booking_hours_clean()). A staff member of Bookings is a panel
 * user, so the person who publishes becomes the bookable staff member,
 * offering every sample service in those hours; no sign-in is made for a
 * sample person.
 *
 * Publish makes the services and the staff member only while Settings >
 * Bookings has no service: a site that set its bookings up keeps them as
 * they are. One more set-up of pg_design_template_publish_setups().
 *
 * The set-up after it, 'booking_mail', gives a template that places the
 * widget its confirmation e-mail: a campaign profile of the action
 * booking_confirmed, switched on and not commercial, with the link that
 * changes the booking. Without a profile the customer gets no e-mail
 * (pg_booking_message_send()). A site with a profile of that action, switched
 * off or not, keeps its own.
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
 * minutes and a price that is an integer of 0 or more (minor units); the
 * staff need weekly hours that stay whole when cleaned. Pure.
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

    $problems = array();
    foreach (array_diff(array_keys($booking), array('services', 'staff')) as $key) {
        $problems[] = 'unknown key ' . $key;
    }

    $services = isset($booking['services']) ? $booking['services'] : null;
    if (!is_array($services) || !$services || (array_values($services) !== $services)) {
        $problems[] = 'services is not a list of services';
        $services = array();
    }

    foreach ($services as $i => $service) {
        if (!is_array($service) || array_diff(array_keys($service), array('name', 'minutes', 'price'))) {
            $problems[] = 'service ' . $i . ' holds keys other than name, minutes, price';
            continue;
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

    $staff = isset($booking['staff']) ? $booking['staff'] : null;
    $hours = (is_array($staff) && isset($staff['hours']) && is_array($staff['hours'])) ? $staff['hours'] : null;
    if (!is_array($staff) || array_diff(array_keys($staff), array('hours')) || !$hours) {
        $problems[] = 'staff is not array(hours => weekly hours)';
    } else {
        // Written as kept: weekdays 1 to 7 in order, each day's ranges in
        // order, none overlapping or touching another.
        $sorted = $hours;
        ksort($sorted);
        if (pg_booking_hours_clean($hours) !== $sorted) {
            $problems[] = 'staff hours change when cleaned';
        }
    }

    return $problems;
}

/**
 * The template's sample bookings, cleaned: the services with a name, a
 * length and a price, and the staff's weekly hours. Empty services when the
 * key is missing or wrong. Pure.
 *
 * @param array $tpl
 * @return array services => list of (name, minutes, price), hours => weekly hours
 */
function pg_design_template_booking($tpl)
{
    $none = array('services' => array(), 'hours' => array());

    if (!is_array($tpl) || !isset($tpl['booking']) || pg_design_template_booking_problems($tpl)) {
        return $none;
    }

    $services = array();
    foreach ($tpl['booking']['services'] as $service) {
        $services[] = array(
            'name'    => trim($service['name']),
            'minutes' => (int) $service['minutes'],
            'price'   => (int) $service['price'],
        );
    }

    return array('services' => $services, 'hours' => pg_booking_hours_clean($tpl['booking']['staff']['hours']));
}

/**
 * The bookings with the weekly hours the publishing person works: their own
 * when they are staff with hours already (Publish keeps those), else the
 * template's. Pure.
 *
 * @param array $booking as pg_design_template_booking()
 * @param mixed $own     booking_staff.hours of the publisher, null when not staff
 * @return array as pg_design_template_booking()
 */
function pg_design_template_booking_staff_hours($booking, $own)
{
    $hours = ($own === null) ? array() : pg_booking_hours_clean($own);

    if ($hours) {
        $booking['hours'] = $hours;
    }

    return $booking;
}

/**
 * Whether Publish makes the template's bookings on this site now: the
 * booking tables are there, the template carries services, and Settings >
 * Bookings has none.
 *
 * @param array $tpl
 * @return bool
 */
function pg_design_template_booking_due($tpl)
{
    if (!pg_design_template_booking($tpl)['services'] || !pg_booking_ready()) {
        return false;
    }

    return !db_value("SELECT 1 FROM booking_services LIMIT 1");
}

/**
 * The items of the bookings Publish makes: one a service, its length beside
 * it, then the staff member with the days they work. Pure but for lang().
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

    if ($booking['services']) {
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
 * Makes the template's services and the publishing person their staff
 * member with the template's weekly hours, while Settings > Bookings has no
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
        );
    }

    pg_booking_settings_save_services(array(), $new, $now);
    pg_booking_settings_start();
    $ids = array_map('intval', (array) db_values("SELECT id FROM booking_services ORDER BY sort_order, id"));
    if (!$ids) {
        return array();
    }

    $member = db_item("SELECT service_ids, hours FROM booking_staff WHERE user_id = '" . (int) $user['id'] . "'");
    if (is_array($member)) {
        $own = json_decode((string) $member['service_ids'], true);
        // Hours of their own stay, and the result lists those.
        $booking = pg_design_template_booking_staff_hours($booking, $member['hours']);
        db_q("UPDATE booking_staff SET service_ids = ?, hours = ?, enabled = 1, updated_at = ? WHERE user_id = ?",
            array(json_encode(array_values(array_unique(array_merge(array_map('intval', is_array($own) ? $own : array()), $ids)))),
                json_encode((object) $booking['hours']), $now, (int) $user['id']));
    } else {
        pg_booking_settings_save_staff(array(), (int) $user['id'], $ids, $now, $booking['hours']);
    }

    log_activity(lang(array(
        'string' => 'publishing the design template "{var:1}" made its sample booking services: {var:2}',
        'vars'   => array(isset($tpl['name']) ? (string) $tpl['name'] : '', implode(', ', array_column($booking['services'], 'name'))))),
        isset($user['username']) ? (string) $user['username'] : '');

    return pg_design_template_booking_items($booking);
}

/**
 * Whether Publish makes the confirmation e-mail's campaign profile now: the
 * template places the booking widget, the booking tables are there, and the
 * site has no profile for a confirmed booking. One that is switched off
 * counts: the site chose to send none.
 *
 * @param array $tpl
 * @return bool
 */
function pg_design_template_booking_mail_due($tpl)
{
    if (!pg_design_template_places_booking($tpl) || !pg_booking_ready()) {
        return false;
    }

    return !db_value("SELECT 1 FROM email_campaign_profiles WHERE action = 'booking_confirmed' LIMIT 1");
}

/**
 * The confirmation e-mail's profile, column => value for
 * pg_email_campaign_profile_save(): plain text, sent as soon as a booking is
 * confirmed, from the site's name and address, with no blind copy. The staff
 * member's and the place's lines, the meeting address and the link drop out
 * when the booking has none. Pure but for lang().
 *
 * @param string $from_name
 * @param string $email_address
 * @return array
 */
function pg_design_template_booking_mail_profile($from_name, $email_address)
{
    $line = function ($label, $field) {
        return $label . ': ^^' . $field . '^^';
    };
    $optional = function ($text) {
        return '[[' . "\n" . $text . '||]]';
    };

    $body = lang(array('string' => 'Hello {var:1},', 'vars' => array('^^booking_name^^'))) . "\n\n"
        . lang('Your appointment is booked.') . "\n\n"
        . $line(lang('Appointment'), 'booking_service')
        . $optional($line(lang('Staff member'), 'booking_staff'))
        . "\n" . $line(lang('Date'), 'booking_date')
        . "\n" . $line(lang('Time'), 'booking_time') . ' (^^booking_zone^^)'
        . $optional($line(lang('Place'), 'booking_place'))
        . $optional($line(lang('Meeting address'), 'booking_meeting_url'))
        . '[[' . "\n\n" . $line(lang('Change or cancel your booking'), 'booking_manage_url') . '||]]';

    $email_address = trim((string) $email_address);

    return array(
        'name'                => lang('Booking Confirmed'),
        'enabled'             => '1',
        'action'              => 'booking_confirmed',
        'action_item_id'      => '0',
        'subject'             => lang(array('string' => 'Your appointment is booked: {var:1}', 'vars' => array('^^booking_service^^, ^^booking_date^^'))),
        'format'              => 'plain_text',
        'body'                => $body,
        'page_id'             => '0',
        'from_name'           => mb_substr(trim((string) $from_name), 0, 100, 'UTF-8'),
        'from_email_address'  => $email_address,
        'reply_email_address' => $email_address,
        'bcc_email_address'   => '',
        'schedule_time'       => '00:00:00',
        'schedule_length'     => '0',
        'schedule_unit'       => 'hours',
        'schedule_period'     => 'after',
        'schedule_base'       => 'action',
        'purpose'             => 'transactional',
    );
}

/**
 * The one item of the confirmation e-mail. Pure but for lang().
 *
 * @return array items
 */
function pg_design_template_booking_mail_items()
{
    return array(array(
        'setup' => 'booking_mail',
        'key'   => 'booking_confirmed',
        'icon'  => 'bi-envelope-check',
        'label' => lang('Booking confirmation e-mail'),
        'line'  => '',
    ));
}

/**
 * @param array $tpl
 * @return array items
 */
function pg_design_template_booking_mail_preview($tpl)
{
    return pg_design_template_booking_mail_due($tpl) ? pg_design_template_booking_mail_items() : array();
}

/**
 * Makes the confirmation e-mail's profile while the site has none, and logs
 * it.
 *
 * @param array $tpl
 * @param array $user
 * @return array items made
 */
function pg_design_template_booking_mail_run($tpl, $user)
{
    if (!pg_design_template_booking_mail_due($tpl) || empty($user['id'])) {
        return array();
    }

    $config = db_item("SELECT organization_name, email_address FROM config LIMIT 1");
    $config = is_array($config) ? $config : array();
    $profile = pg_design_template_booking_mail_profile($config['organization_name'] ?? '', $config['email_address'] ?? '');

    if (pg_email_campaign_profile_save(0, $profile, (int) $user['id']) <= 0) {
        return array();
    }

    log_activity(lang(array(
        'string' => 'publishing the design template "{var:1}" made the campaign profile "{var:2}"',
        'vars'   => array(isset($tpl['name']) ? (string) $tpl['name'] : '', $profile['name']))),
        isset($user['username']) ? (string) $user['username'] : '');

    return pg_design_template_booking_mail_items();
}
