<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What a booking tells its customer and the rest of the site (2026.11.0,
 * 11.0.161): the booking.created, booking.confirmed, booking.rescheduled,
 * booking.cancelled and booking.completed events for webhooks and Flows, the e-mails of the four
 * campaign profile actions booking_confirmed, booking_reminder,
 * booking_rescheduled and booking_cancelled with an .ics attachment, the text
 * messages of the same four, and the reminders before a booking starts.
 *
 * Every path that changes a booking calls pg_booking_changed() once after its
 * write: pg_booking_confirm() does for a new booking, the agenda, the manage
 * page and the API for a move or a cancellation. A mail is a campaign made
 * from the site's enabled profiles of the action (no profile, no mail); a
 * text is queued only while its SMS event is switched on.
 *
 * The reminders run in the general job: a reminder is due at its moment
 * (the start less the policy's reminder hours) for a confirmed booking that
 * stood as it is at that moment. The run keeps the time it last looked in
 * config_text booking_reminders_at and sends the moments that fell since, so
 * each reminder goes once without a column of its own; a run after a long
 * stop sends only the nearest reminder of a booking, never an old one.
 *
 * Two people booked under one e-mail address or phone number (a parent, two
 * children) get built-in texts that name whose booking it is
 * (pg_booking_message_person()); every other text stays as it is.
 *
 * An .ics file's UID ends in the Hostname its booking was made under, which
 * config_text booking_uid_hosts keeps (pg_booking_uid_host()).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/ics_text.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/booking_staff_bell.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/booking_contact.php');

/**
 * The campaign profile actions of the bookings, in the order the form lists
 * them.
 *
 * @return string[]
 */
function pg_booking_mail_actions()
{
    return array('booking_confirmed', 'booking_reminder', 'booking_rescheduled', 'booking_cancelled');
}

/**
 * The mail action and SMS event of a booking event, '' when it sends nothing
 * to the customer (a new request only announces itself).
 *
 * @param string $event created, confirmed, rescheduled, cancelled, reminder
 * @return string
 */
function pg_booking_message_action($event)
{
    $actions = array(
        'confirmed'   => 'booking_confirmed',
        'reminder'    => 'booking_reminder',
        'rescheduled' => 'booking_rescheduled',
        'cancelled'   => 'booking_cancelled',
    );

    return isset($actions[$event]) ? $actions[$event] : '';
}

/**
 * The mail-merge fields a booking profile fills in, as the profile form lists
 * them.
 *
 * @return array field name => what it holds
 */
function pg_booking_mail_field_meanings()
{
    return array(
        'booking_service'    => lang('the booked service'),
        'booking_staff'      => lang('the staff member who takes the booking'),
        'booking_resource'   => lang('the room or device the booking took, where it is named to the customer'),
        'booking_date'       => lang('the day of the booking'),
        'booking_time'       => lang('the start and end time of the booking'),
        'booking_zone'       => lang('the time zone the times are given in'),
        'booking_start'      => lang('the start, as a date and time that takes a %%format%%'),
        'booking_place'      => lang('the place of the booking: the one given to its service, or the address of the business'),
        'booking_name'       => lang('the customer\'s name'),
        'booking_reference'  => lang('the booking\'s number'),
        'booking_manage_url' => lang('a link where the customer moves or cancels the booking'),
        'booking_meeting_url' => lang('the staff member\'s meeting address, for a booking made through their meeting link'),
        'booking_contact'    => lang('the business\'s name, phone number and e-mail address for bookings'),
    );
}

/**
 * A booking's time with the zone it is written in beside it (pure), for a
 * reader who may be in another one: "09:00 (Europe/Istanbul)".
 *
 * @param string $time
 * @param string $zone
 * @return string
 */
function pg_booking_with_zone($time, $zone)
{
    return (((string) $time === '') || ((string) $zone === '')) ? (string) $time : $time . ' (' . $zone . ')';
}

/**
 * The day, the time range and the zone of a booking in the site's zone and
 * formats (pure). A time in the hour the clocks repeat names its zone
 * (pg_booking_range_zones()).
 *
 * @param int    $start
 * @param int    $end
 * @param string $zone       a time zone name; the PHP zone when not valid
 * @param string $date_code  date() code of the day, e.g. 'j/n/Y'
 * @param string $time_code  date() code of a time, e.g. 'H:i'
 * @return array date, time, zone, start ('Y-m-d H:i:s' wall clock)
 */
function pg_booking_message_times($start, $end, $zone, $date_code, $time_code)
{
    try {
        $tz = new DateTimeZone((string) $zone);
    } catch (\Exception $exception) {
        $tz = new DateTimeZone(date_default_timezone_get());
    }

    $from = new DateTime('@' . (int) $start);
    $from->setTimezone($tz);
    $until = new DateTime('@' . (int) $end);
    $until->setTimezone($tz);

    $time = $from->format($time_code);

    // A whole day (23 to 25 hours) ends at the hour it starts: its end names
    // its day, or the range reads as no time at all.
    if ((int) $end > (int) $start) {
        $zones = pg_booking_range_zones($start, $end, $tz->getName());
        $time .= $zones[0] . ' – ' . (((int) $end - (int) $start >= 82800) ? $until->format($date_code) . ' ' : '') . $until->format($time_code) . $zones[1];
    } else {
        $repeated = pg_booking_repeated_zone($start, $tz->getName());
        $time .= ($repeated !== '') ? ' ' . $repeated : '';
    }

    return array(
        'date'  => $from->format($date_code),
        'time'  => $time,
        'zone'  => $tz->getName(),
        'start' => $from->format('Y-m-d H:i:s'),
    );
}

/**
 * The business's address on one line, from the site's organization settings
 * (pure: the values come in). '' with nothing but a country: a new site
 * knows that alone, and it tells a visitor no place to come to.
 *
 * @param array $parts address_1, address_2, city, state, zip_code, country
 * @return string
 */
function pg_booking_place_text($parts)
{
    if (!pg_organization_address_given($parts)) {
        return '';
    }

    $line = array();

    foreach (array('address_1', 'address_2') as $key) {
        if (isset($parts[$key]) && (trim((string) $parts[$key]) !== '')) {
            $line[] = trim((string) $parts[$key]);
        }
    }

    $town = trim(trim((string) ($parts['zip_code'] ?? '')) . ' ' . trim((string) ($parts['city'] ?? '')));

    foreach (array($town, trim((string) ($parts['state'] ?? '')), trim((string) ($parts['country'] ?? ''))) as $piece) {
        if ($piece !== '') {
            $line[] = $piece;
        }
    }

    return implode(', ', $line);
}

/**
 * Whether this installation stores a service's place (2026.11.0, 11.0.449).
 *
 * @return bool
 */
function pg_booking_place_ready()
{
    return pg_schema_has('booking_services', 'place');
}

/**
 * Where a booking takes place, on one line: the place its service has now,
 * else the organization's address.
 *
 * @param array $row pg_booking_message_row(); a row without service_place
 *                   names the organization's address
 * @return string
 */
function pg_booking_place($row)
{
    $place = trim((string) ($row['service_place'] ?? ''));

    return ($place !== '') ? $place : pg_booking_organization_place();
}

/**
 * The organization's address on one line.
 *
 * @return string
 */
function pg_booking_organization_place()
{
    $parts = array();

    foreach (array('address_1', 'address_2', 'city', 'state', 'zip_code', 'country') as $key) {
        $constant = 'ORGANIZATION_' . strtoupper($key);
        $parts[$key] = defined($constant) ? (string) constant($constant) : '';
    }

    return pg_booking_place_text($parts);
}

/**
 * The manage link of a booking, drawn again from its row: the same link
 * every message of the booking carries, moved or not. '' without a key or for
 * a booking that has no link.
 *
 * @param int    $id
 * @param string $stored bookings.manage_token
 * @return string
 */
function pg_booking_manage_url($id, $stored)
{
    $token = pg_booking_manage_token($id, $stored, pg_booking_key());

    if ($token === '') {
        return '';
    }

    $base = defined('URL_SCHEME') ? URL_SCHEME . HOSTNAME_SETTING . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY : '';

    // In the language the booking was made in, while its request lasts.
    return pg_tr_script_url($base . '/booking_manage.php?b=' . (int) $id . '&t=' . $token);
}

/**
 * A booking's row with the names its messages need: the service's name and
 * place, the staff member's name (pg_booking_staff_public_name()), those of
 * the rooms and devices it took (pg_booking_rows_took()), and what became of
 * its deposit (pg_booking_deposit_rows()). Null when the tables are not there or
 * the booking is gone.
 *
 * @param int $id
 * @return array|null
 */
function pg_booking_message_row($id)
{
    if (((int) $id <= 0) || !pg_booking_ready()) {
        return null;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/booking_resources.php');

    $row = db_item(
        "SELECT
            bookings.*,
            booking_services.name AS service_name," . (pg_booking_place_ready() ? '
            booking_services.place AS service_place,' : '') . "
            booking_staff.user_id AS staff_user_id,
            contacts.first_name AS staff_first_name,
            contacts.last_name AS staff_last_name" . pg_booking_row_took_sql() . "
        FROM bookings
        LEFT JOIN booking_services ON booking_services.id = bookings.service_id
        LEFT JOIN booking_staff ON booking_staff.id = bookings.staff_id
        LEFT JOIN user ON user.user_id = booking_staff.user_id
        LEFT JOIN contacts ON contacts.id = user.user_contact
        WHERE bookings.id = '" . (int) $id . "'");

    if (!$row) {
        return null;
    }

    $row['staff_name'] = pg_booking_staff_public_name($row['staff_first_name'], $row['staff_last_name']);

    return pg_booking_deposit_rows(pg_booking_rows_took(array($row)))[0];
}

/**
 * The rooms and devices a booking's customer is told of (pure): the names of
 * those it took that are named to customers. A cancelled booking has none any
 * more, and one hidden from customers is not hinted at.
 *
 * @param array $row a row of pg_booking_rows_took()
 * @return string '' for none
 */
function pg_booking_resources_told($row)
{
    return ((string) ($row['status'] ?? '') !== 'cancelled') ? trim((string) ($row['resources_told'] ?? '')) : '';
}

/**
 * A staff member's name as pg_booking_message_row() gives it, '' when they
 * are gone or have none.
 *
 * @param int $staff_id booking_staff.id
 * @return string
 */
function pg_booking_staff_name_of($staff_id)
{
    $row = db_item(
        "SELECT contacts.first_name, contacts.last_name
        FROM booking_staff
        LEFT JOIN user ON user.user_id = booking_staff.user_id
        LEFT JOIN contacts ON contacts.id = user.user_contact
        WHERE booking_staff.id = '" . (int) $staff_id . "'");

    return $row ? pg_booking_staff_public_name($row['first_name'], $row['last_name']) : '';
}

/**
 * The staff member's name a customer sees (pure): the contact's first and
 * last name, '' when it has none. The row reaches the unauthenticated manage
 * page, the customer mails and the .ics file, so the panel login name is
 * never used as a fallback; an empty name is left out by those readers.
 *
 * @param mixed $first_name contacts.first_name
 * @param mixed $last_name  contacts.last_name
 * @return string
 */
function pg_booking_staff_public_name($first_name, $last_name)
{
    return pg_contact_display_name($first_name, $last_name);
}

/**
 * What a booking's messages say about it (pure): the values of the mail and
 * SMS fields.
 *
 * @param array $row     pg_booking_message_row()
 * @param array $context zone, date_code, time_code, place, manage_url,
 *                       contact (pg_booking_contact())
 * @return array field name (without the booking_ prefix) => text
 */
function pg_booking_message_values($row, $context)
{
    $times = pg_booking_message_times((int) $row['start_at'], (int) $row['end_at'], (string) ($context['zone'] ?? ''), (string) ($context['date_code'] ?? 'Y-m-d'), (string) ($context['time_code'] ?? 'H:i'));

    return array(
        'service'    => (string) ($row['service_name'] ?? ''),
        'staff'      => (string) ($row['staff_name'] ?? ''),
        'resource'   => pg_booking_resources_told($row),
        'date'       => $times['date'],
        'time'       => $times['time'],
        'zone'       => $times['zone'],
        'start'      => $times['start'],
        'place'      => (string) ($context['place'] ?? ''),
        'name'       => (string) ($row['name'] ?? ''),
        'reference'  => (string) (int) ($row['id'] ?? 0),
        'manage_url' => (string) ($context['manage_url'] ?? ''),
        'meeting_url' => (string) ($context['meeting_url'] ?? ''),
        'contact'    => isset($context['contact']) ? pg_booking_contact_line($context['contact']) : '',
    );
}

/**
 * Whether two bookings are under two people's names (pure). One person may
 * be written in several ways: another case or order, without a middle name,
 * with an initial, by the first or the last name alone. No name tells
 * nothing.
 *
 * @param mixed $one   bookings.name
 * @param mixed $other bookings.name
 * @return bool
 */
function pg_booking_names_differ($one, $other)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/contact_of_person.php');

    if (!pg_person_name_words($one) || !pg_person_name_words($other)) {
        return false;
    }

    // An umlaut is one letter or two, on either side.
    foreach (array(array(false, false), array(true, false), array(false, true)) as $two_letters) {
        $few = pg_person_name_words($one, $two_letters[0]);
        $many = pg_person_name_words($other, $two_letters[1]);

        if (count($few) > count($many)) {
            list($few, $many) = array($many, $few);
        }

        if (pg_person_words_turned($few, $many) || pg_person_words_within($few, $many, true)) {
            return false;
        }
    }

    return true;
}

/**
 * A booking's name as a built-in text carries it (pure): one line of at most
 * 40 characters, cut at a word. The booking form is open to anybody and the
 * text goes to the number typed there, so only what a name is made of stays:
 * no address a phone would make a link of and no number to call.
 *
 * @param mixed $name bookings.name
 * @return string
 */
function pg_booking_person_text($name)
{
    $name = is_scalar($name) ? (string) $name : '';
    $name = preg_replace(array('/[^\p{L}\p{M}\p{N}\x{200C}\x{200D} .,&\'’-]+/u', '/\d[\d .-]{3,}/u', '/\.(?=[^\s.])/u', '/\s+/u'), array(' ', ' ', '. ', ' '), $name);
    $name = trim((string) $name, ' .,&-');

    if (mb_strlen($name, 'UTF-8') > 40) {
        $cut = mb_substr($name, 0, 41, 'UTF-8');
        $space = mb_strrpos($cut, ' ', 0, 'UTF-8');
        $name = rtrim(mb_substr($cut, 0, ($space !== false) ? $space : 40, 'UTF-8'), ' .,&-');
    }

    return $name;
}

/**
 * The name a booking's built-in texts give, '' for none (pure): only while
 * another booking of the same e-mail address or phone number is under another
 * person's name.
 *
 * @param array   $row    name, email, phone
 * @param array[] $others other bookings ahead: name, email, phone
 * @return string
 */
function pg_booking_message_person_among($row, $others)
{
    $email = mb_strtolower(trim((string) ($row['email'] ?? '')), 'UTF-8');
    $phone = pg_phone_search_national($row['phone'] ?? '');

    foreach ($others as $other) {
        $shared = (($email !== '') && ($email === mb_strtolower(trim((string) $other['email']), 'UTF-8')))
            || (($phone !== '') && ($phone === pg_phone_search_national($other['phone'])));

        if ($shared && pg_booking_names_differ($row['name'] ?? '', $other['name'])) {
            return pg_booking_person_text($row['name']);
        }
    }

    return '';
}

/**
 * The name a booking's built-in texts give now, '' for none. Asked when a
 * message is written, and for an e-mail again when it is sent, so a second
 * booking made or cancelled meanwhile counts. The bookings ahead are read by
 * their start (idx_start), in one query.
 *
 * @param array $row pg_booking_message_row()
 * @return string
 */
function pg_booking_message_person($row)
{
    if (((int) ($row['id'] ?? 0) <= 0) || (trim((string) ($row['name'] ?? '')) === '')) {
        return '';
    }

    $email = trim((string) ($row['email'] ?? ''));
    $digits = pg_phone_search_national($row['phone'] ?? '');
    $shared = ($email !== '') ? array(pg_email_address_sql('email', $email)) : array();

    // The digits in their order, whatever stands between them; the whole
    // number is compared by pg_booking_message_person_among().
    if ($digits !== '') {
        $shared[] = "phone LIKE '%" . implode('%', str_split($digits)) . "%'";
    }

    if (!$shared) {
        return '';
    }

    $others = db_items(
        "SELECT name, email, phone FROM bookings
        WHERE
            start_at > '" . time() . "'
            AND status IN ('requested', 'confirmed')
            AND id <> '" . (int) $row['id'] . "'
            AND name <> '" . e($row['name']) . "'
            AND (" . implode(' OR ', $shared) . ")
        LIMIT 200");

    return pg_booking_message_person_among($row, is_array($others) ? $others : array());
}

/**
 * A service as a built-in text names it: with the person the booking is for
 * after it, "Haircut (Ayşe Yılmaz)", when there is one to name, and in a text
 * message with the room, "Haircut (Room 2)" (pure).
 *
 * @param string $service
 * @param string $person  pg_booking_message_person()
 * @param string $room    pg_booking_resource_short()
 * @return string
 */
function pg_booking_service_for($service, $person, $room = '')
{
    $beside = implode(', ', array_filter(array((string) $person, (string) $room), 'strlen'));

    return ($beside !== '') ? trim($service . ' (' . $beside . ')') : (string) $service;
}

/**
 * The rooms and devices as a built-in text message names them (pure): at most
 * 40 characters, cut at a word, as each character is paid for.
 *
 * @param string $names pg_booking_resources_told()
 * @return string
 */
function pg_booking_resource_short($names)
{
    $names = trim((string) preg_replace('/\s+/u', ' ', (string) $names));

    if (mb_strlen($names, 'UTF-8') <= 40) {
        return $names;
    }

    $cut = mb_substr($names, 0, 40, 'UTF-8');
    $space = mb_strrpos($cut, ' ', 0, 'UTF-8');

    return rtrim(($space !== false) ? mb_substr($cut, 0, $space, 'UTF-8') : $cut, ' ,') . '...';
}

/**
 * The subject of a booking's mail before its fields are filled: the built-in
 * one (pg_booking_mail_words()), in whatever language it is, names the
 * person after the service. A subject the site wrote is given back as it is.
 *
 * @param string $subject the profile's
 * @param string $person  pg_booking_message_person()
 * @return string
 */
function pg_booking_mail_subject($subject, $person)
{
    if ((string) $person === '') {
        return (string) $subject;
    }

    foreach (pg_booking_mail_subject_texts() as $text) {
        foreach (pg_lang_wordings($text) as $wording) {
            if (trim((string) $subject) === str_replace('{var:1}', '^^booking_service^^, ^^booking_date^^', $wording)) {
                return str_replace('^^booking_service^^', pg_booking_service_for('^^booking_service^^', $person), (string) $subject);
            }
        }
    }

    return (string) $subject;
}

/**
 * The mail-merge fields of a booking (pure), every one of
 * pg_booking_mail_field_meanings() in the shape replace_variables() takes.
 *
 * @param array $values pg_booking_message_values()
 * @return array
 */
function pg_booking_mail_fields($values)
{
    $fields = array();

    foreach (array_keys(pg_booking_mail_field_meanings()) as $name) {
        $key = substr($name, strlen('booking_'));
        $fields[] = array(
            'name' => $name,
            'data' => (string) ($values[$key] ?? ''),
            'type' => ($key === 'start') ? 'date and time' : '',
        );
    }

    return $fields;
}

/**
 * The context of a booking's messages on this site: its zone, formats (the
 * day in the form of the language spoken now, pg_tr_locale(), on the site's
 * own language in the site's order), place, manage link, for a booking made through a meeting link the staff
 * member's meeting address as it stands now, how to reach the business,
 * whether the customer can no longer change the booking online, and whether
 * its unpaid order was cancelled with it.
 *
 * @param array $row
 * @return array
 */
function pg_booking_message_context($row)
{
    $date_code = pg_tr_locale('date');

    if ($date_code === '') {
        $date_code = (function_exists('get_date_format_code') && defined('DATE_FORMAT')) ? get_date_format_code() . '/Y' : 'Y-m-d';
    }

    return array(
        'zone'       => date_default_timezone_get(),
        'date_code'  => $date_code,
        'time_code'  => pg_time_format_code(),
        'place'      => pg_booking_place($row),
        'manage_url' => ((string) $row['status'] !== 'cancelled') ? pg_booking_manage_url((int) $row['id'], (string) ($row['manage_token'] ?? '')) : '',
        'meeting_url' => pg_booking_message_meeting_url($row),
        'contact'    => pg_booking_contact(),
        'closed'     => pg_booking_change_closed($row, pg_booking_policy(), time()),
        'order_ended' => pg_booking_cancel_order_ended($row),
    );
}

/**
 * The meeting address a booking's messages carry: the staff member's, read
 * when the message is made, for a booking made through their meeting link
 * only; '' for every other booking and a cancelled one.
 *
 * @param array $row pg_booking_message_row()
 * @return string
 */
function pg_booking_message_meeting_url($row)
{
    if (((string) ($row['source'] ?? '') !== PG_BOOKING_LINK_SOURCE) || ((string) ($row['status'] ?? '') === 'cancelled')) {
        return '';
    }

    return pg_booking_link_booking_meeting_url($row, pg_booking_link_meeting_url((int) ($row['staff_user_id'] ?? 0)));
}

/**
 * A host as a UID writes it: lower case, only what a host name is made of,
 * localhost for none (pure).
 *
 * @param string $host
 * @return string
 */
function pg_booking_uid_host_clean($host)
{
    $host = preg_replace('/[^a-z0-9.-]/', '', strtolower((string) $host));

    return ($host !== '') ? $host : 'localhost';
}

/**
 * The stored hosts, oldest first: one line each, the booking id after which
 * it counts, a space and the host. A line of another shape is left out
 * (pure).
 *
 * @param string $text config_text booking_uid_hosts
 * @return array[] array(after, host)
 */
function pg_booking_uid_hosts_read($text)
{
    $hosts = array();

    foreach (explode("\n", (string) $text) as $line) {
        if (preg_match('/^([0-9]+) ([a-z0-9.-]+)$/D', trim($line), $match)) {
            $hosts[] = array((int) $match[1], $match[2]);
        }
    }

    return $hosts;
}

/**
 * The stored hosts with the site's Hostname of now (pure). The first one
 * covers every booking there is; a changed one only the bookings made after
 * it, so those already in a customer's calendar keep theirs. A host no
 * booking was made under is dropped, and an empty Hostname adds nothing to a
 * record there is.
 *
 * @param string $text     config_text booking_uid_hosts
 * @param string $hostname the site's Hostname
 * @param int    $last_id  the highest booking id
 * @return string the same text when nothing changes
 */
function pg_booking_uid_hosts_next($text, $hostname, $last_id)
{
    $hosts = pg_booking_uid_hosts_read($text);
    $host = pg_booking_uid_host_clean($hostname);

    if ($hosts) {
        $current = end($hosts);

        if ((trim((string) $hostname) === '') || ($current[1] === $host)) {
            return (string) $text;
        }
    }

    $kept = array();

    foreach ($hosts as $entry) {
        if ($entry[0] < (int) $last_id) {
            $kept[] = $entry;
        }
    }

    $kept[] = array($kept ? (int) $last_id : 0, $host);

    return implode("\n", array_map(function ($entry) {
        return $entry[0] . ' ' . $entry[1];
    }, $kept));
}

/**
 * The host of one booking's UID (pure).
 *
 * @param string $text     config_text booking_uid_hosts
 * @param int    $id       the booking
 * @param string $hostname taken when nothing is stored
 * @return string
 */
function pg_booking_uid_host_of($text, $id, $hostname)
{
    $found = '';

    foreach (pg_booking_uid_hosts_read($text) as $entry) {
        if (($found === '') || ($entry[0] < (int) $id)) {
            $found = $entry[1];
        }
    }

    return ($found !== '') ? $found : pg_booking_uid_host_clean($hostname);
}

/**
 * The stored hosts, brought up to the site's Hostname. Read past the
 * request's cache of pg_config_text(), as a run that writes several files
 * may have changed them. A request whose write came second takes what the
 * first one wrote.
 *
 * @return string config_text booking_uid_hosts
 */
function pg_booking_uid_hosts()
{
    if (!function_exists('pg_config_text_claim') || !pg_schema_has('config_text')) {
        return '';
    }

    $sql = "SELECT value FROM config_text WHERE name = 'booking_uid_hosts'";
    $hostname = defined('HOSTNAME_SETTING') ? (string) HOSTNAME_SETTING : '';
    $stored = (string) db_value($sql);

    // The bookings are asked for only when there is something to write.
    if (pg_booking_uid_hosts_next($stored, $hostname, 0) === $stored) {
        return $stored;
    }

    $next = pg_booking_uid_hosts_next($stored, $hostname, (int) db_value("SELECT MAX(id) FROM bookings"));

    if (pg_config_text_claim('booking_uid_hosts', $stored, $next)) {
        return $next;
    }

    return (string) db_value($sql);
}

/**
 * The host a booking's UID ends in: the Hostname the booking was made under,
 * so a calendar still knows the entry after the site moved to a new address,
 * and a copy of the site on another address gives its own bookings its own.
 *
 * @param int $id
 * @return string
 */
function pg_booking_uid_host($id)
{
    return pg_booking_uid_host_of(pg_booking_uid_hosts(), $id, defined('HOSTNAME_SETTING') ? (string) HOSTNAME_SETTING : '');
}

/**
 * A booking as an .ics calendar file (pure). One VEVENT under METHOD:PUBLISH
 * with a UID that stays the booking's, so a calendar that took the first
 * file updates the same entry from a later one: SEQUENCE grows with every
 * change, a moved booking carries its new times and a cancelled one STATUS
 * CANCELLED. Times in UTC. A meeting address is a CONFERENCE (RFC 7986) and
 * a line of the description, and the place when the site has no address.
 *
 * @param array $booking id, start_at, end_at, status, created_at, updated_at,
 *                       service_name, staff_name, resources_told
 * @param array $context host (pg_booking_uid_host()), store, place, manage_url,
 *                       meeting_url, person (pg_booking_message_person())
 * @param int   $now     DTSTAMP
 * @return string CRLF line endings
 */
function pg_booking_ics($booking, $context, $now)
{
    $utc = function ($time) {
        return gmdate('Ymd\THis\Z', (int) $time);
    };

    $status = (string) ($booking['status'] ?? '');
    $states = array('cancelled' => 'CANCELLED', 'requested' => 'TENTATIVE', 'held' => 'TENTATIVE');
    $service = pg_booking_service_for(trim((string) ($booking['service_name'] ?? '')), (string) ($context['person'] ?? ''));
    $store = trim((string) ($context['store'] ?? ''));
    $staff = trim((string) ($booking['staff_name'] ?? ''));
    $resources = pg_booking_resources_told($booking);
    $manage = (string) ($context['manage_url'] ?? '');
    $meeting = (string) ($context['meeting_url'] ?? '');
    // A URI value is written as it is: one with a space or a control
    // character is left out rather than break the file.
    $meeting = (preg_match('/^https?:\/\/[^\s\x00-\x1F\x7F]+$/iD', $meeting) === 1) ? $meeting : '';
    $place = trim((string) ($context['place'] ?? ''));

    $summary = (($service !== '') && ($store !== '')) ? $service . ' - ' . $store : (($service !== '') ? $service : $store);

    $description = array();

    if ($staff !== '') {
        $description[] = $staff;
    }

    if ($resources !== '') {
        $description[] = $resources;
    }

    if ($meeting !== '') {
        $description[] = $meeting;
    }

    if ($manage !== '') {
        $description[] = $manage;
    }

    $lines = array(
        'BEGIN:VCALENDAR',
        'VERSION:2.0',
        'PRODID:-//Pinegrap//Bookings//EN',
        'CALSCALE:GREGORIAN',
        'METHOD:PUBLISH',
        'BEGIN:VEVENT',
        'UID:booking-' . (int) $booking['id'] . '@' . pg_booking_uid_host_clean($context['host'] ?? ''),
        'DTSTAMP:' . $utc($now),
        'DTSTART:' . $utc($booking['start_at']),
        'DTEND:' . $utc($booking['end_at']),
        'SEQUENCE:' . max(0, (int) ($booking['updated_at'] ?? 0) - (int) ($booking['created_at'] ?? 0)),
        'STATUS:' . (isset($states[$status]) ? $states[$status] : 'CONFIRMED'),
        'SUMMARY:' . pg_ics_text($summary),
    );

    if (($place !== '') || ($meeting !== '')) {
        $lines[] = 'LOCATION:' . pg_ics_text(($place !== '') ? $place : $meeting);
    }

    if ($meeting !== '') {
        $lines[] = 'CONFERENCE;VALUE=URI:' . $meeting;
    }

    if ($description) {
        $lines[] = 'DESCRIPTION:' . pg_ics_text(implode("\n", $description));
    }

    if ($manage !== '') {
        $lines[] = 'URL:' . $manage;
    }

    $lines[] = 'END:VEVENT';
    $lines[] = 'END:VCALENDAR';

    return implode("\r\n", array_map('pg_ics_fold', $lines)) . "\r\n";
}

/**
 * The .ics attachment of a booking campaign's mail, read at the send so it
 * carries the booking as it stands. Null when the campaign is not a
 * booking's or the booking is gone.
 *
 * @param array $campaign a row with action and action_item_id
 * @return array|null name, content, type
 */
function pg_booking_ics_attachment($campaign)
{
    $action = (string) ($campaign['action'] ?? '');
    $id = (int) ($campaign['action_item_id'] ?? 0);

    if (($id <= 0) || !in_array($action, pg_booking_mail_actions(), true)) {
        return null;
    }

    $row = pg_booking_message_row($id);

    if (!$row) {
        return null;
    }

    $context = pg_booking_message_context($row) + array(
        'host'  => pg_booking_uid_host($id),
        'store' => defined('ORGANIZATION_NAME') ? (string) ORGANIZATION_NAME : '',
        'person' => pg_booking_message_person($row),
    );

    return array(
        'name'    => 'booking-' . $id . '.ics',
        'content' => pg_booking_ics($row, $context, time()),
        'type'    => 'text/calendar',
    );
}

/**
 * What a booking.* event carries (pure): ids, times in ISO 8601 UTC, the
 * status and the source, and the names a booking mail fills (service_name,
 * staff_name, '' when unknown); never the manage token or its link. A move
 * adds the start and the staff member the booking had before; the one that
 * is the same did not change.
 *
 * @param array $row
 * @param array $before the row before a move, with its staff_name; empty for
 *                      every other event
 * @return array
 */
function pg_booking_event_payload($row, $before = array())
{
    $iso = function ($time) {
        return gmdate('Y-m-d\TH:i:s\Z', (int) $time);
    };

    return array(
        'id'         => (int) $row['id'],
        'service_id' => (int) $row['service_id'],
        'staff_id'   => (int) $row['staff_id'],
        'user_id'    => (int) $row['user_id'],
        'name'       => (string) $row['name'],
        'email'      => pg_privacy_shown_address($row['email'], 'api'),
        'start_at'   => $iso($row['start_at']),
        'end_at'     => $iso($row['end_at']),
        'status'     => (string) $row['status'],
        'source'     => (string) $row['source'],
        'service_name' => (string) ($row['service_name'] ?? ''),
        'staff_name'   => (string) ($row['staff_name'] ?? ''),
    ) + ($before ? array(
        'previous_start_at'   => $iso($before['start_at']),
        'previous_staff_id'   => (int) $before['staff_id'],
        'previous_staff_name' => (string) ($before['staff_name'] ?? ''),
    ) : array());
}

/**
 * The SMS reference of a booking's message: once per event and start, so a
 * moved booking is told again and a repeated call is not. A reminder names
 * its hours too: sms_outbox.reference is unique, so the 2-hour reminder
 * under the 24-hour one's reference would never be queued. A move names the
 * time it was written as well: a booking moved back to a start it had
 * before would otherwise repeat that earlier move's reference.
 *
 * @param array  $row
 * @param string $event
 * @param int    $hours a reminder's hours before the start, 0 for none
 * @return string
 */
function pg_booking_sms_reference($row, $event, $hours = 0)
{
    $reference = 'booking:' . (int) $row['id'] . ':' . $event . (((int) $hours > 0) ? '-' . (int) $hours . 'h' : '') . ':' . (int) $row['start_at'];

    return ($event === 'rescheduled') ? $reference . ':' . (int) ($row['updated_at'] ?? 0) : $reference;
}

/**
 * Mails and texts the customer of a booking for one event, in their
 * language: that of their own translated page, else the one the site knows
 * of them (pg_booking_guest_language()), else the site's. The first moved
 * or cancelled booking gives the site its profile of the event. Quiet: a
 * profile switched off or deleted, no address or number, or SMS switched off
 * sends nothing and stops nothing.
 *
 * @param array  $row   pg_booking_message_row()
 * @param string $event confirmed, reminder, rescheduled, cancelled
 * @param int    $hours a reminder's hours before the start
 * @return void
 */
function pg_booking_message_send($row, $event, $hours = 0)
{
    $action = pg_booking_message_action($event);

    if ($action === '') {
        return;
    }

    if ((pg_privacy_shown_address($row['email']) !== '') && in_array($event, array('rescheduled', 'cancelled'), true)) {
        pg_booking_mail_profile_ensure($action);
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/booking_link_again.php');
    $language = pg_tr_active() ? '' : pg_booking_guest_language($row);
    $build = function () use ($row, $event, $hours, $action) {
        pg_booking_message_write($row, $event, $hours, $action);
    };

    if ($language !== '') {
        pg_auto_campaign_renderer_language();
        pg_tr_hold_language($language, $build);
    } else {
        pg_site_lang($build, true);
    }
}

/**
 * Writes the mail and the text of pg_booking_message_send() in the language
 * spoken now.
 *
 * @param array  $row
 * @param string $event
 * @param int    $hours
 * @param string $action
 * @return void
 */
function pg_booking_message_write($row, $event, $hours, $action)
{
    $context = pg_booking_message_context($row);
    $values = pg_booking_message_values($row, $context);
    // In the customer's language, as the manage link is; the mail's
    // sentences carry the name in the middle of a text.
    $values['service'] = pg_tr_data_text($values['service']);
    $person = pg_booking_message_person($row);

    if (pg_privacy_shown_address($row['email']) !== '') {
        // The name and the account tell apart people who share an address.
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/contact_of_person.php');
        $contact_id = pg_contact_of_person($row['email'], $row['name'] ?? '', (int) ($row['user_id'] ?? 0));

        create_auto_email_campaigns(array(
            'action'           => $action,
            'campaign_item_id' => (int) $row['id'],
            'contact_id'       => $contact_id,
            'email_address'    => (string) $row['email'],
            'words'            => function ($profile) use ($action) {
                return pg_booking_mail_words_read($action, $profile);
            },
            'subject'          => function ($subject) use ($person) {
                return pg_booking_mail_subject($subject, $person);
            },
            'body'             => function ($body) use ($context) {
                return pg_booking_mail_body($body, $context['closed'], $context['contact'], $context['order_ended']);
            },
            'fields'           => pg_booking_mail_fields($values),
            'data'             => array('booking' => $row),
        ));
    }

    if (((string) $row['phone'] !== '') && function_exists('pg_sms_message_queue')) {
        pg_sms_message_queue($action, (string) $row['phone'], array(
            'name'       => $values['name'],
            'service'    => $values['service'],
            'built_in'   => array(
                'service'    => pg_booking_service_for($values['service'], $person, pg_booking_resource_short($values['resource'])),
                'time'       => pg_booking_with_zone($values['time'], $values['zone']),
                // In the language the built-in text is written in.
                'manage_url' => pg_site_lang(function () use ($values, $context) {
                    return pg_booking_sms_manage($values['manage_url'], $context['closed'], $context['contact']);
                }, true),
            ),
            'resource'   => $values['resource'],
            'date'       => $values['date'],
            'time'       => $values['time'],
            'zone'       => $values['zone'],
            'manage_url' => $values['manage_url'],
            'contact'    => pg_booking_contact_way($context['contact']),
        ), pg_booking_sms_reference($row, $event, $hours), ($event === 'reminder') ? (int) $row['start_at'] : 0);
    }
}

/**
 * The ways a change of a booking reaches its customer (pure): a mail needs a
 * switched-on campaign profile of the event and an address, a text its
 * switched-on message and a number. A live flow that mails the customer
 * counts where no profile does.
 *
 * @param string   $event        confirmed, rescheduled, cancelled
 * @param array    $row          with email and phone
 * @param string[] $mail_actions actions of the switched-on campaign profiles
 * @param string[] $sms_events   the switched-on text messages
 * @param bool     $flow         pg_booking_flow_mails()
 * @return string[] of mail, text and flow
 */
function pg_booking_message_ways($event, $row, $mail_actions, $sms_events, $flow = false)
{
    $action = pg_booking_message_action($event);
    $ways = array();

    if ($action === '') {
        return $ways;
    }

    if ((trim(pg_privacy_shown_address($row['email'] ?? '')) !== '') && in_array($action, (array) $mail_actions, true)) {
        $ways[] = 'mail';
    }

    if ((trim((string) ($row['phone'] ?? '')) !== '') && in_array($action, (array) $sms_events, true)) {
        $ways[] = 'text';
    }

    if ($flow && (trim(pg_privacy_shown_address($row['email'] ?? '')) !== '') && !in_array('mail', $ways, true)) {
        $ways[] = 'flow';
    }

    return $ways;
}

/**
 * pg_booking_message_ways() with what this site has switched on: the one
 * reader every screen asks before a booking is changed.
 *
 * @param string $event
 * @param array  $row
 * @return string[]
 */
function pg_booking_message_ways_now($event, $row)
{
    $action = pg_booking_message_action($event);
    $mails = array();
    $texts = array();

    if ($action === '') {
        return array();
    }

    if (pg_booking_mail_goes($action, $row)) {
        $mails[] = $action;
    }

    if (function_exists('pg_sms_message_settings') && pg_sms_ready()) {
        $settings = pg_sms_message_settings();

        if (!empty($settings[$action]['on'])) {
            $texts[] = $action;
        }
    }

    return pg_booking_message_ways($event, $row, $mails, $texts, !$mails && pg_booking_flow_mails($action));
}

/**
 * What a screen says before a booking is changed: how the customer hears of
 * it, or that nobody tells them and the shop has to. Pure but for lang().
 *
 * @param string[] $ways pg_booking_message_ways_now()
 * @return string plain text
 */
function pg_booking_message_ahead_text($ways)
{
    if (in_array('text', $ways, true)) {
        return in_array('mail', $ways, true)
            ? lang('The customer is told by e-mail and text message.')
            : lang('The customer is told by text message.');
    }

    if (in_array('mail', $ways, true)) {
        return lang('The customer is told by e-mail.');
    }

    return in_array('flow', $ways, true)
        ? lang('A Workspace flow writes to the customer about this.')
        : lang('The customer gets no e-mail or text about this. Please tell them yourself.');
}

/**
 * The customer's messages that a change of the booking leaves without a
 * meaning while they still wait to go out (pure). A cancelled booking takes
 * back everything that says it stands, a moved one its reminder; the waiting
 * e-mails are written again from the booking as it is at the send
 * (campaign_present_text.php), a text message keeps its earlier time.
 *
 * @param string $event the booking event
 * @return array mail and sms, each a list of booking message actions
 */
function pg_booking_messages_outdated($event)
{
    $standing = array('booking_confirmed', 'booking_reminder', 'booking_rescheduled');

    if ($event === 'cancelled') {
        return array('mail' => $standing, 'sms' => $standing);
    }

    return ($event === 'rescheduled')
        ? array('mail' => array('booking_reminder'), 'sms' => $standing)
        : array('mail' => array(), 'sms' => array());
}

/**
 * Takes back a booking's messages that wait (the mail server refused them for
 * now, the job stood still, the profile sends later) and that the change has
 * made untrue. Without it a refused reminder went out after the mail that
 * the booking is cancelled. One already sent or on its way is left.
 *
 * @param int    $id
 * @param string $event
 * @return int how many were taken back
 */
function pg_booking_messages_withdraw($id, $event)
{
    $outdated = pg_booking_messages_outdated($event);
    $withdrawn = 0;

    if ($outdated['mail']) {
        $result = db_q(
            "UPDATE email_campaigns
            SET status = 'cancelled', last_modified_user_id = 0, last_modified_timestamp = UNIX_TIMESTAMP()
            WHERE (type = 'automatic') AND (status IN ('ready', 'paused')) AND (action_item_id = ?)
                AND (action IN ('" . implode("', '", $outdated['mail']) . "'))
                AND NOT EXISTS (
                    SELECT 1 FROM email_recipients
                    WHERE (email_recipients.email_campaign_id = email_campaigns.id)
                        AND ((email_recipients.complete = '1')" . (pg_email_retry_ready() ? " OR (email_recipients.claimed_at > 0)" : '') . "))",
            array((string) (int) $id));
        $withdrawn += $result ? max(0, (int) mysqli_affected_rows(db::$con)) : 0;
    }

    if ($outdated['sms'] && pg_schema_has('sms_outbox', 'reference')) {
        // pg_booking_sms_reference(): booking:<id>:<event>..., a reminder's
        // with its hours.
        $events = array_map(function ($action) {
            return substr($action, strlen('booking_'));
        }, $outdated['sms']);
        $result = db_q(
            "DELETE FROM sms_outbox WHERE (status = 'queued') AND (reference REGEXP ?)",
            array('^booking:' . (int) $id . ':(' . implode('|', $events) . ')[:-]'));
        $withdrawn += $result ? max(0, (int) mysqli_affected_rows(db::$con)) : 0;
    }

    return $withdrawn;
}

/**
 * The condition of a booking's "moved" e-mails that still wait: nobody got
 * one and no run holds it.
 *
 * @param int $id the booking
 * @return string
 */
function pg_booking_moved_mail_waiting_sql($id)
{
    return "type = 'automatic' AND status IN ('ready', 'paused') AND action_item_id = '" . (int) $id . "' AND action = 'booking_rescheduled'
        AND NOT EXISTS (
            SELECT 1 FROM email_recipients
            WHERE (email_recipients.email_campaign_id = email_campaigns.id)
                AND ((email_recipients.complete = '1')" . (pg_email_retry_ready() ? " OR (email_recipients.claimed_at > 0)" : '') . "))";
}

/**
 * Of the waiting "moved" e-mails, the ones a later one of the same campaign
 * profile stands in for. Pure.
 *
 * @param array $rows id, email_campaign_profile_id
 * @return int[]
 */
function pg_booking_moved_mails_older($rows)
{
    $newest = array();

    foreach ($rows as $row) {
        $profile = (int) $row['email_campaign_profile_id'];
        $newest[$profile] = max($newest[$profile] ?? 0, (int) $row['id']);
    }

    $older = array();

    foreach ($rows as $row) {
        if ((int) $row['id'] < $newest[(int) $row['email_campaign_profile_id']]) {
            $older[] = (int) $row['id'];
        }
    }

    return $older;
}

/**
 * Leaves one waiting "moved" e-mail per campaign profile, the newest. Each
 * is written again from the booking as it is at the send, so after a second
 * move the customer would get the same mail twice.
 *
 * @param int $id the booking
 * @return void
 */
function pg_booking_moved_mail_once($id)
{
    $waiting = pg_booking_moved_mail_waiting_sql($id);
    $older = pg_booking_moved_mails_older((array) db_items("SELECT id, email_campaign_profile_id FROM email_campaigns WHERE " . $waiting));

    if ($older) {
        db_q("UPDATE email_campaigns SET status = 'cancelled', last_modified_user_id = 0, last_modified_timestamp = ? WHERE id IN (" . implode(', ', $older) . ") AND " . $waiting, array(time()));
    }
}

/**
 * Tells the site and the customer that a booking changed, after the change
 * is written: the booking.<event> event, then the mail and the text of the
 * event. A completed booking (marked done) mails nothing; its event starts
 * the satisfaction surveys that follow bookings (feedback_sends.php). A
 * throw is logged and stops nothing: the booking stands.
 *
 * @param int    $id
 * @param string $event created, confirmed, rescheduled, cancelled, completed
 * @param bool   $tell  false announces the event but sends the customer no
 *                      mail or text (a booking cancelled after its end)
 * @param array  $before the bookings row before a move (rescheduled only):
 *                       the event says where the booking stood
 * @param array  $order  about the unpaid deposit order a cancel ends:
 *                       pg_booking_cancel_order_end()'s keep, by_customer
 *                       and user_id
 * @return bool whether the booking was found
 */
function pg_booking_changed($id, $event, $tell = true, $before = array(), $order = array())
{
    if (!in_array($event, array('created', 'confirmed', 'rescheduled', 'cancelled', 'completed'), true)) {
        return false;
    }

    try {
        $row = pg_booking_message_row($id);

        if (!$row) {
            return false;
        }

        // Before the event and the message, which say what became of it.
        if (($event === 'cancelled') && pg_booking_cancel_order_end($row, array('tell' => $tell) + $order)) {
            $row = pg_booking_message_row($id);
        }

        if (($event !== 'rescheduled') || !$before) {
            $before = array();
        } elseif ((int) $before['staff_id'] === (int) $row['staff_id']) {
            $before['staff_name'] = $row['staff_name'];
        } else {
            $before['staff_name'] = pg_booking_staff_name_of($before['staff_id']);
        }

        pg_announce('booking.' . $event, pg_booking_event_payload($row, $before));

        // Also when the customer is not told: what waits is no longer true.
        pg_booking_messages_withdraw($id, $event);

        if ($tell) {
            pg_booking_message_send($row, $event);

            if ($event === 'rescheduled') {
                pg_booking_moved_mail_once($id);
            }
        }

        // A flow that waits for the booking's time waits for the new one.
        if ($event === 'rescheduled') {
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/booking_flow_wait.php');
            pg_booking_flow_waits_follow($id, $row['start_at'], $row['end_at']);
        }
    } catch (\Throwable $exception) {
        log_activity(pg_log_lang(array(
            'string' => 'The messages of booking {var:1} could not be prepared: {var:2}',
            'vars'   => array((int) $id, $exception->getMessage()),
        )), 'UNKNOWN');

        return false;
    }

    return true;
}

/**
 * Whether the customer's e-mail of a booking event was made: its profile is
 * switched on and may write to this customer. The row carries the database
 * server's clock, the change the web server's: five minutes between them do
 * not hide it.
 *
 * @param int    $id
 * @param string $event confirmed, rescheduled, cancelled
 * @param int    $since the time the change was written
 * @return bool
 */
function pg_booking_message_mailed($id, $event, $since)
{
    return (bool) db_value(
        "SELECT id FROM email_campaigns
        WHERE action = '" . e(pg_booking_message_action($event)) . "' AND action_item_id = '" . (int) $id . "'
            AND type = 'automatic' AND status <> 'cancelled' AND created_timestamp >= '" . ((int) $since - 300) . "'
        LIMIT 1");
}

/**
 * The ways a change of a booking that is written did reach for its
 * customer: the e-mail and the text message that were made, or a live flow
 * where no e-mail was.
 *
 * @param array  $row   the bookings row
 * @param string $event confirmed, rescheduled, cancelled
 * @param int    $since the time the change was written
 * @return string[] of mail, text and flow
 */
function pg_booking_message_ways_made($row, $event, $since)
{
    $id = (int) $row['id'];
    $ways = array();

    if (pg_booking_message_mailed($id, $event, $since)) {
        $ways[] = 'mail';
    }

    // pg_booking_sms_reference(): booking:<id>:<event>:<start>.
    if (pg_schema_has('sms_outbox', 'reference')
        && db_value(
            "SELECT id FROM sms_outbox
            WHERE reference LIKE '" . e(escape_like('booking:' . $id . ':' . $event . ':')) . "%'
                AND created_at >= '" . ((int) $since - 300) . "'
            LIMIT 1")) {
        $ways[] = 'text';
    }

    if (!in_array('mail', $ways, true) && (trim(pg_privacy_shown_address($row['email'] ?? '')) !== '') && pg_booking_flow_mails(pg_booking_message_action($event))) {
        $ways[] = 'flow';
    }

    return $ways;
}

/**
 * What the staff read after a change the customer should hear of: what is on
 * its way to them, or that nothing is. Pure but for lang().
 *
 * @param string[] $ways pg_booking_message_ways_made()
 * @return string plain text
 */
function pg_booking_message_told_text($ways)
{
    if (in_array('text', $ways, true)) {
        return in_array('mail', $ways, true)
            ? lang('An e-mail and a text message to the customer are on their way.')
            : lang('A text message to the customer is on its way.');
    }

    if (in_array('mail', $ways, true)) {
        return lang('An e-mail to the customer is on its way.');
    }

    return in_array('flow', $ways, true)
        ? lang('A Workspace flow writes to the customer about this.')
        : lang('No e-mail or text message was sent to the customer. Please tell them yourself.');
}

/**
 * Tells the staff on the booking's screen how the customer hears of a change
 * just written: beside what was done, or as a warning with the way to the
 * messages when nobody tells them.
 *
 * @param liveform $notice the screen's
 * @param array    $row    the bookings row
 * @param string   $event  confirmed, rescheduled, cancelled
 * @param int      $since  the time the change was written
 * @param array    $user   the row validate_user() returned
 * @return void
 */
function pg_booking_message_told_notice($notice, $row, $event, $since, $user)
{
    $ways = pg_booking_message_ways_made($row, $event, $since);
    $text = h(pg_booking_message_told_text($ways)) . pg_booking_messages_link($ways, $user);

    if ($ways) {
        $notice->add_notice($text);
    } else {
        $notice->add_warning($text);
    }
}

/**
 * The way to Settings > Bookings > Messages, for beside a line that says
 * nobody tells the customer.
 *
 * @param string[] $ways pg_booking_message_ways_now() or _made()
 * @param array    $user the row validate_user() returned
 * @return string HTML; '' where a message goes and for who may not open it
 */
function pg_booking_messages_link($ways, $user)
{
    if ($ways) {
        return '';
    }

    // Loads the settings registry too.
    $link = pg_settings_link('bookings', 'pgset-booking-messages');

    return pg_settings_may_open('bookings', $user) ? ' <a href="' . h($link) . '">' . h(lang('Open the booking messages')) . '</a>' : '';
}

/**
 * The event a status change announces (pure): a booking that becomes
 * confirmed or cancelled, or completed when staff mark it done; '' for any
 * other move (no-show, an unchanged status). A hold confirmed goes through
 * pg_booking_confirm(), which announces it itself.
 *
 * @param string $from
 * @param string $to
 * @return string confirmed, cancelled, completed or ''
 */
function pg_booking_status_event($from, $to)
{
    if (($from === $to) || ($from === 'held')) {
        return '';
    }

    if ($to === 'done') {
        return 'completed';
    }

    return in_array($to, array('confirmed', 'cancelled'), true) ? $to : '';
}

/**
 * A new booking (not a hold): booking.created, and booking.confirmed with its
 * mail when it was confirmed at once. The staff are told of one the customer
 * made (pg_booking_staff_bell()).
 *
 * @param int         $id
 * @param string      $status requested or confirmed
 * @param string|null $source where it was made or its hold confirmed; null
 *                            reads the booking's own (a deposit paid)
 * @return void
 */
function pg_booking_created($id, $status, $source = null)
{
    if (!pg_booking_changed($id, 'created')) {
        return;
    }

    if ($status === 'confirmed') {
        pg_booking_changed($id, 'confirmed');
    }

    if ($source === null) {
        $source = (string) db_value("SELECT source FROM bookings WHERE id = '" . (int) $id . "'");
    }

    if (pg_booking_staff_bell_by_customer($source)) {
        pg_booking_staff_bell($id, ($status === 'confirmed') ? 'created' : 'requested');
    }
}

/**
 * The reminder a booking is due now, if any (pure). A reminder's moment is
 * the start less its hours; it is due when the moment fell after the last
 * run and by now, the booking stood as it is at that moment (not changed
 * after it), and no nearer reminder's moment has passed: after a long stop
 * only the nearest one goes.
 *
 * @param int   $start_at
 * @param int   $updated_at
 * @param int[] $hours      reminder hours
 * @param int   $last       the last run's time
 * @param int   $now
 * @return int the hours of the due reminder, 0 for none
 */
function pg_booking_reminder_due($start_at, $updated_at, $hours, $last, $now)
{
    $start_at = (int) $start_at;
    $now = (int) $now;

    if ($start_at <= $now) {
        return 0;
    }

    $hours = array_values(array_unique(array_filter(array_map('intval', (array) $hours), function ($hour) {
        return $hour > 0;
    })));

    // Nearest first: the smallest hours whose moment has passed wins.
    sort($hours);

    foreach ($hours as $hour) {
        $moment = $start_at - ($hour * 3600);

        if ($moment > $now) {
            continue;
        }

        return (($moment > (int) $last) && ((int) $updated_at <= $moment)) ? $hour : 0;
    }

    return 0;
}

/**
 * The policy's reminder hours: the settings' list, 24 and 2 while none is
 * stored.
 *
 * @return int[]
 */
function pg_booking_reminder_hours()
{
    if (function_exists('pg_booking_policy')) {
        $policy = pg_booking_policy();

        if (isset($policy['reminder_hours']) && is_array($policy['reminder_hours'])) {
            return array_values(array_map('intval', $policy['reminder_hours']));
        }
    }

    return array(24, 2);
}

/**
 * The general job's reminder pass: the confirmed bookings whose reminder
 * moment fell since the last pass get the booking_reminder mail and text.
 * The pass time is written before anything is sent, so a pass that dies
 * loses its reminders rather than sending them twice, and only while it still
 * holds the time this pass read, so two overlapping runs never both send.
 *
 * @param int $now
 * @return int how many reminders went out
 */
function pg_booking_reminders_run($now)
{
    $now = (int) $now;

    if (!pg_booking_ready() || !function_exists('pg_config_text_save')) {
        return 0;
    }

    // Recorded on every pass, reminders on or not: the Hostname has to be
    // known before it changes, also when no file is written until then.
    pg_booking_uid_hosts();

    $hours = pg_booking_reminder_hours();

    if (!$hours) {
        return 0;
    }

    $stored = pg_config_text('booking_reminders_at');
    // A first pass looks back one tick; a pass after a long stop no further
    // than a day.
    $last = ($stored !== '') ? max((int) $stored, $now - 86400) : $now - 900;

    // Claimed against the value read: of two general job runs that read the
    // same pass time, only the one whose write changed the row sends.
    if (!pg_config_text_claim('booking_reminders_at', $stored, (string) $now)) {
        return 0;
    }

    $rows = db_items(
        "SELECT id, start_at, updated_at FROM bookings
        WHERE
            status = 'confirmed'
            AND start_at > '" . $now . "'
            AND start_at <= '" . ($now + max($hours) * 3600) . "'
            AND start_at > '" . ($last + min($hours) * 3600) . "'
        ORDER BY start_at");

    $sent = 0;

    foreach ($rows as $candidate) {
        $due = pg_booking_reminder_due($candidate['start_at'], $candidate['updated_at'], $hours, $last, $now);

        if ($due === 0) {
            continue;
        }

        try {
            $row = pg_booking_message_row((int) $candidate['id']);

            if ($row) {
                pg_booking_message_send($row, 'reminder', $due);
                $sent++;
            }
        } catch (\Throwable $exception) {
            log_activity(pg_log_lang(array(
                'string' => 'The messages of booking {var:1} could not be prepared: {var:2}',
                'vars'   => array((int) $candidate['id'], $exception->getMessage()),
            )), 'UNKNOWN');
        }
    }

    return $sent;
}
