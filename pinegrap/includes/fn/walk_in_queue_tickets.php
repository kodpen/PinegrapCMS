<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Taking a walk-in queue number and following it: the public page
 * (queue.php) and staff on a place's screen add a number; the person's page
 * opens by the number's signed link and reads where it stands; "Leave the
 * queue" ends it. A number gets a notice when it is taken and when few are
 * ahead, each once, and one called notice for each call: a number put back
 * to waiting (moved back by Not here, sent to another service) is told
 * again when a desk calls it anew. They go to the phone given for the
 * number, by WhatsApp or else SMS, and by e-mail when neither takes the
 * message. They are service messages (kind queue): no marketing consent is
 * asked and they carry no promotion. The reading and the texts are pure;
 * the rest needs pg_waiting_ready().
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/** People one number may stand for when the place asks. */
const PG_WAITING_PARTY_MAX = 50;

/** Days of handled numbers the estimate reads. */
const PG_WAITING_HANDLED_DAYS = 14;

/**
 * The notice bits a number keeps when it waits again: all but the called
 * bit (4), so its next call is told and "N are ahead" is not sent twice.
 */
const PG_WAITING_NOTICE_KEEP_ON_WAIT_AGAIN = 251;

/** Seconds a notice may wait in its queue before it is no longer worth sending. */
const PG_WAITING_NOTICE_EXPIRES = 7200;

/** Seconds in which a second press of Take a number gets the number just taken. */
const PG_WAITING_REPEAT_SECONDS = 60;

/**
 * The join form read back: the service (the only one when the place has
 * one), and the optional name, phone, e-mail and party size. A priority
 * group is read only where it is asked (the kiosk, staff); "I have a
 * booking" only where the place folds bookings in, and then the phone or
 * the e-mail it was made with is needed. Pure but for pg_sms_number().
 *
 * @param array $post
 * @param array $place          services, settings as decoded
 * @param bool  $ask_priority   whether the form offers the priority groups
 * @param bool  $takes_bookings pg_waiting_takes_bookings()
 * @return array values => array(service, name, phone, email, party_size, priority, booking), error ('' when it may be taken)
 */
function pg_waiting_join_input($post, $place, $ask_priority = false, $takes_bookings = false)
{
    $post = is_array($post) ? $post : array();
    $keys = array_column((array) $place['services'], 'key');
    $service = is_scalar($post['service'] ?? null) ? (string) $post['service'] : '';

    if ((count($keys) === 1) && ($service === '')) {
        $service = $keys[0];
    }

    $phone_typed = pg_waiting_text($post['phone'] ?? '', 40);
    $phone = ($phone_typed === '') ? '' : pg_sms_number($phone_typed);
    $email = pg_email_address_pasted(pg_waiting_text($post['email'] ?? '', 190));
    $party = empty($place['settings']['party_size']) ? 0 : pg_waiting_int($post['party_size'] ?? '', 1, PG_WAITING_PARTY_MAX, 1);
    $priority = $ask_priority ? pg_waiting_priority_clean($post['priority'] ?? '', $place['settings']['priority'] ?? array()) : '';
    $booking = $takes_bookings && !empty($post['booking']);
    $error = '';

    if (!in_array($service, $keys, true)) {
        $error = lang('Choose a service.');
    } elseif (($phone_typed !== '') && ($phone === '')) {
        $error = lang('This phone number cannot be read.');
    } elseif (($email !== '') && (filter_var($email, FILTER_VALIDATE_EMAIL) === false)) {
        $error = lang('This e-mail address cannot be read.');
    } elseif ($booking && ($phone === '') && ($email === '')) {
        $error = lang('Give the phone or e-mail you booked with.');
    }

    return array(
        'values' => array('service' => $service, 'name' => pg_waiting_text($post['name'] ?? '', 100), 'phone' => $phone, 'email' => $email, 'party_size' => $party, 'priority' => $priority, 'booking' => $booking),
        'error'  => $error,
    );
}

/**
 * Whether a press of Take a number repeats the one before: the number this
 * browser (or kiosk) took a moment ago for the same service still waits.
 * Then that number is given again instead of a second one: two presses,
 * or a form sent again, never take two. Pure but for the zone.
 *
 * @param array|null $kept    the number held in the session, as its row
 * @param string     $service the service asked for now
 * @param array      $place   pg_waiting_place_get()
 * @param int        $now
 * @return bool
 */
function pg_waiting_take_repeated($kept, $service, $place, $now)
{
    if (!is_array($kept) || (($kept['state'] ?? '') !== 'waiting') || ((string) ($kept['service'] ?? '') !== (string) $service)) {
        return false;
    }

    return in_array((int) $kept['day'], pg_waiting_place_queue_days($place, $now), true) && ((int) $now - (int) $kept['joined_at'] <= PG_WAITING_REPEAT_SECONDS);
}

/**
 * Whether a number may be taken by a way now: the place is open and the way
 * is switched on (qr, site, kiosk); staff add one whenever it is open.
 * Pure.
 *
 * @param array  $place status, settings
 * @param string $way   qr, site, kiosk or staff
 * @return bool
 */
function pg_waiting_way_open($place, $way)
{
    if (($place['status'] ?? '') !== 'open') {
        return false;
    }

    if ($way === 'staff') {
        return true;
    }

    return !empty($place['settings']['ways'][$way]);
}

/**
 * A notice's text: the place's own when it wrote one, else the standard
 * one, with {number}, {desk}, {link}, {place} and {ahead} filled. Pure.
 *
 * @param string $kind   taken, ahead or called
 * @param string $custom the place's text, '' for the standard one
 * @param array  $values number, desk, link, place, ahead
 * @return string
 */
function pg_waiting_notice_text($kind, $custom, $values)
{
    $standard = array(
        'taken'  => lang('Your number at {place} is {number}. See your turn here: {link}'),
        'ahead'  => lang('{place}: {ahead} ahead of {number}. Please come close. {link}'),
        'called' => lang('{number}: it is your turn. Please go to {desk}.'),
    );
    $text = (trim((string) $custom) !== '') ? (string) $custom : ($standard[$kind] ?? '');
    $fill = array();

    foreach (array('number', 'desk', 'link', 'place', 'ahead') as $name) {
        $fill['{' . $name . '}'] = (string) ($values[$name] ?? '');
    }

    return trim(strtr($text, $fill));
}

/**
 * The bit a notice sets on its number, so each goes once: taken and ahead
 * once per number, called once per call (the bit is cleared when the
 * number waits again). Pure.
 *
 * @param string $kind
 * @return int 0 for an unknown kind
 */
function pg_waiting_notice_bit($kind)
{
    $bits = array('taken' => 1, 'ahead' => 2, 'called' => 4);

    return $bits[$kind] ?? 0;
}

/**
 * Whether a notice of this kind may still be claimed on a number with
 * these bits: what the conditional UPDATE of pg_waiting_notify() checks.
 * Pure.
 *
 * @param string $kind
 * @param int    $bits the number's notices
 * @return bool
 */
function pg_waiting_notice_due($kind, $bits)
{
    $bit = pg_waiting_notice_bit($kind);

    return ($bit !== 0) && (((int) $bits & $bit) === 0);
}

/**
 * A number's notice bits once it waits again: the called bit is cleared so
 * the next call is told; taken and ahead stay. Pure.
 *
 * @param int $bits
 * @return int
 */
function pg_waiting_notices_waiting_again($bits)
{
    return (int) $bits & PG_WAITING_NOTICE_KEEP_ON_WAIT_AGAIN;
}

/**
 * The SET item that clears the called bit, written in the same UPDATE that
 * puts a number back to waiting.
 *
 * @return string
 */
function pg_waiting_notices_wait_again_sql()
{
    return 'notices = notices & ' . PG_WAITING_NOTICE_KEEP_ON_WAIT_AGAIN;
}

/**
 * The SMS and WhatsApp reference of a notice. The outbox drops a message
 * whose reference it has seen, so a called notice carries its call time:
 * a number called anew after waiting again gets a reference of its own,
 * while one call keeps one. Pure.
 *
 * @param array  $ticket id, called_at
 * @param string $kind
 * @return string at most 64 characters
 */
function pg_waiting_notice_reference($ticket, $kind)
{
    $reference = 'queue:' . (int) $ticket['id'] . ':' . $kind;

    return ($kind === 'called') ? $reference . ':' . (int) ($ticket['called_at'] ?? 0) : $reference;
}

/**
 * The roads a number's notice is tried on, in their order: the phone first
 * (WhatsApp, then SMS), then the e-mail address, each when the place's
 * switch is on and the number has what it needs. Pure.
 *
 * @param array  $notices the place's notices settings
 * @param string $phone
 * @param string $email
 * @return array of 'whatsapp', 'sms' and 'email'
 */
function pg_waiting_notice_roads($notices, $phone, $email)
{
    $given = array('whatsapp' => (string) $phone, 'sms' => (string) $phone, 'email' => (string) $email);
    $roads = array();

    foreach ($given as $road => $address) {
        if (($address !== '') && !empty($notices[$road])) {
            $roads[] = $road;
        }
    }

    return $roads;
}

/**
 * Why the site sends no WhatsApp message for a queue notice, whoever it is
 * for: what pg_whatsapp_message_queue() refuses before it looks at the
 * number.
 *
 * @param array $kinds the notices asked about; one that can go is enough
 * @return string '' when it does
 */
function pg_waiting_whatsapp_refusal($kinds = array('taken', 'ahead', 'called'))
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/whatsapp.php');

    if (function_exists('pg_demo') && pg_demo()) {
        return lang('No WhatsApp message is sent from a demonstration site.');
    }

    if (!pg_whatsapp_queue_ready() || !pg_whatsapp_ready()) {
        return lang('WhatsApp is not set up.');
    }

    $settings = pg_whatsapp_message_settings();

    foreach ($kinds as $kind) {
        $event = $settings['queue_' . $kind];

        if (!$event['on']) {
            continue;
        }

        list($name, $language) = array_pad(explode('|', $event['template'], 2), 2, '');
        $template = pg_whatsapp_template_find($name, $language);

        if (pg_whatsapp_message_components($template, $event['vars'], array())['ok'] && (strtoupper((string) $template['category']) !== 'MARKETING')) {
            return '';
        }
    }

    return lang('No WhatsApp template is ready for the queue\'s messages.');
}

/**
 * Why each of a place's switched-on notice channels cannot send on this
 * site.
 *
 * @param array $notices the place's notices settings
 * @param array $kinds   the notices asked about
 * @return array channel => reason, for those that cannot
 */
function pg_waiting_notice_refusals($notices, $kinds = array('taken', 'ahead', 'called'))
{
    return array_filter(array(
        'whatsapp' => empty($notices['whatsapp']) ? '' : pg_waiting_whatsapp_refusal($kinds),
        'sms'      => empty($notices['sms']) ? '' : pg_sms_site_refusal(),
    ));
}

/**
 * What a person has to give to be told when their turn comes: 'phone' when
 * the site can send a message to one, else 'email' when the place sends
 * e-mails, '' when nothing is sent. Pure.
 *
 * @param array $notices  the place's notices settings
 * @param array $refusals pg_waiting_notice_refusals()
 * @return string
 */
function pg_waiting_notice_asks($notices, $refusals)
{
    $roads = array_diff(pg_waiting_notice_roads($notices, '1', '1'), array_keys($refusals));

    if (array_intersect($roads, array('whatsapp', 'sms'))) {
        return 'phone';
    }

    return $roads ? 'email' : '';
}

/**
 * The line under the fields of the number page and the kiosk: what to give
 * to be told, '' when the place tells nobody.
 *
 * @param array $notices the place's notices settings
 * @return string
 */
function pg_waiting_notice_promise($notices)
{
    $lines = array(
        'phone' => lang('Give a phone number to get a message when your turn comes.'),
        'email' => lang('Give an e-mail address to get a message when your turn comes.'),
    );

    return $lines[pg_waiting_notice_asks($notices, pg_waiting_notice_refusals($notices, array('called')))] ?? '';
}

/**
 * Whether the "almost your turn" notice is due: the number waits with no
 * more ahead than the place's setting and it was not sent. Pure.
 *
 * @param int|null $ahead   null when the number is not waiting
 * @param int      $setting tell when this many are ahead
 * @param int      $bits    the number's notices
 * @return bool
 */
function pg_waiting_ahead_due($ahead, $setting, $bits)
{
    return ($ahead !== null) && ((int) $ahead <= (int) $setting) && (((int) $bits & pg_waiting_notice_bit('ahead')) === 0);
}

/**
 * What the person's page says about a number: a headline, a line under it,
 * and whether it is over (the page then stops reading). Pure.
 *
 * @param string   $state
 * @param int|null $ahead
 * @param int|null $minutes the estimate as shown, null for none
 * @param string   $desk    the desk's name once called
 * @return array state, final, headline, line
 */
function pg_waiting_status_view($state, $ahead, $minutes, $desk)
{
    $view = array('state' => (string) $state, 'final' => true, 'headline' => '', 'line' => '');

    if ($state === 'waiting') {
        $view['final'] = false;
        $view['headline'] = ((int) $ahead > 0) ? lang(array('string' => '{var:1} ahead of you', 'vars' => array((int) $ahead))) : lang('You are next');
        $view['line'] = ((int) $minutes > 0) ? lang(array('string' => 'About {var:1} minutes', 'vars' => array((int) $minutes))) : '';
    } elseif ($state === 'called') {
        $view['final'] = false;
        $view['headline'] = lang('It is your turn');
        $view['line'] = ($desk !== '') ? lang(array('string' => 'Please go to {var:1}.', 'vars' => array($desk))) : lang('Please go to the desk.');
    } elseif ($state === 'served') {
        $view['headline'] = lang('Thank you');
        $view['line'] = lang('You have been served.');
    } elseif ($state === 'left') {
        $view['headline'] = lang('You left the queue');
        $view['line'] = lang('Take a new number if you still need to be seen.');
    } else {
        $view['headline'] = lang('You were called');
        $view['line'] = lang('You were not here when called. Take a new number if you still need to be seen.');
    }

    return $view;
}

/**
 * A number's page link. Pure.
 *
 * @param string $page  queue.php's address
 * @param int    $id
 * @param string $token pg_waiting_ticket_token()
 * @return string
 */
function pg_waiting_ticket_link($page, $id, $token)
{
    return $page . '?n=' . (int) $id . '&t=' . $token;
}

/**
 * queue.php's full address, for a notice's link.
 *
 * @return string
 */
function pg_waiting_page_url()
{
    return (defined('URL_SCHEME') ? URL_SCHEME . HOSTNAME_SETTING . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY : '') . '/queue.php';
}

/**
 * Why a number is refused, in the person's words.
 *
 * @param string $code  pg_waiting_join_refusal() or 'way'
 * @param array  $place
 * @return string
 */
function pg_waiting_refusal_text($code, $place)
{
    if ($code === 'cap') {
        return lang('No more numbers are given today. Please come again another day.');
    }

    if ($code === 'closing') {
        return lang('The wait would pass the closing time, so no more numbers are given today.');
    }

    if ($code === 'booking') {
        return lang('No booking for today was found with this phone or e-mail. Take a number without it, or ask at the desk.');
    }

    $text = (string) ($place['settings']['closed_text'] ?? '');

    return ($text !== '') ? $text : lang('Numbers are not given now. Please try again within the opening hours.');
}

/**
 * How many of the same service stand before a number taken now, in the
 * calling order: a priority person stands before those without, a booking
 * that came early stands at its booked time (so a walk-in taken now may
 * stand before it). Pure.
 *
 * @param array  $waiting    pg_waiting_place_waiting() rows
 * @param string $service
 * @param string $priority   the new number's priority group, '' for none
 * @param int    $booking_at the new number's booked time, 0 for a walk-in
 * @param int    $now
 * @param int    $grace_seconds
 * @return int
 */
function pg_waiting_join_ahead($waiting, $service, $priority, $booking_at, $now, $grace_seconds)
{
    $waiting[] = array('id' => PHP_INT_MAX, 'service' => (string) $service, 'joined_at' => (int) $now, 'priority' => (string) $priority, 'booking_at' => (int) $booking_at);

    return (int) pg_waiting_ahead($waiting, PHP_INT_MAX, (int) $grace_seconds);
}

/**
 * The numbers waiting at a place now, as the order rules take them.
 *
 * @param int   $place_id
 * @param int[] $days     pg_waiting_place_queue_days()
 * @return array list of array(id, service, joined_at, priority, booking_at, moved_back, called_at, notices)
 */
function pg_waiting_place_waiting($place_id, $days)
{
    return (array) db_items("SELECT id, service, joined_at, priority, booking_at, moved_back, called_at, notices FROM waiting_tickets WHERE place_id = '" . (int) $place_id . "' AND state = 'waiting' AND " . pg_waiting_queue_days_sql($days));
}

/**
 * The estimate in seconds before a number with so many ahead, from the
 * service's handled numbers of the last 14 days and the open desks serving
 * it; null when there is none.
 *
 * @param array  $place
 * @param string $service
 * @param int    $ahead
 * @param int    $now
 * @return int|null
 */
function pg_waiting_estimate($place, $service, $ahead, $now)
{
    $durations = array();

    foreach (db_items("SELECT called_at, done_at FROM waiting_tickets WHERE place_id = '" . (int) $place['id'] . "' AND service = '" . e($service) . "' AND state = 'served' AND called_at > 0 AND done_at > called_at AND joined_at >= '" . ((int) $now - PG_WAITING_HANDLED_DAYS * 86400) . "'") as $row) {
        $durations[] = (int) $row['done_at'] - (int) $row['called_at'];
    }

    $minutes = 0;

    foreach ($place['services'] as $item) {
        if ($item['key'] === $service) {
            $minutes = (int) $item['minutes'];
        }
    }

    $desks = array_map(function ($desk) {
        return array('state' => $desk['state'], 'services' => json_decode((string) $desk['services'], true));
    }, (array) db_items("SELECT state, services FROM waiting_desks WHERE place_id = '" . (int) $place['id'] . "'"));

    return pg_waiting_estimate_seconds($ahead, pg_waiting_handling_seconds($durations, $minutes), pg_waiting_open_desks($desks, $service));
}

/**
 * What pg_waiting_take() checks before it writes: the way, the hours, the
 * daily cap, the closing time and the booking named. The API's rehearsal
 * runs it too, so a rehearsal meets the same refusals as the real take.
 *
 * @param array  $place  pg_waiting_place_get()
 * @param array  $values pg_waiting_join_input() values
 * @param string $way    qr, site, kiosk or staff
 * @param int    $now
 * @return array error ('' when allowed, else as pg_waiting_take()), day, letter, ahead, booking
 */
function pg_waiting_take_check($place, $values, $way, $now)
{
    $result = array('error' => 'way', 'day' => 0, 'letter' => '', 'ahead' => 0, 'booking' => null);

    if (!pg_waiting_way_open($place, $way)) {
        return $result;
    }

    $day = pg_waiting_place_day($place, $now);
    $letter = '';

    foreach ($place['services'] as $service) {
        if ($service['key'] === $values['service']) {
            $letter = $service['letter'];
        }
    }

    $waiting = pg_waiting_place_waiting($place['id'], pg_waiting_place_queue_days($place, $now));
    $grace = (int) $place['settings']['grace_minutes'] * 60;
    $ahead = pg_waiting_join_ahead($waiting, $values['service'], (string) ($values['priority'] ?? ''), 0, $now, $grace);
    $taken = (int) db_value("SELECT COUNT(*) FROM waiting_tickets WHERE place_id = '" . (int) $place['id'] . "' AND day = '" . $day . "'");
    $closes = pg_waiting_closes_at($place['hours'], $place['exceptions'], $now, new DateTimeZone(date_default_timezone_get()));
    $error = pg_waiting_join_refusal($taken, $place['settings']['cap'], pg_waiting_estimate($place, $values['service'], $ahead + 1, $now), $now, $closes);
    $booking = null;

    if (!empty($values['booking']) && ($error !== 'closed')) {
        $booking = pg_waiting_booking_find($place, $values['phone'], $values['email'], $now, $values['name']);
        $error = $booking ? '' : 'booking';
    }

    // A booking stands at its booked time: the people ahead are counted again.
    if (($error === '') && ($booking !== null)) {
        $ahead = pg_waiting_join_ahead($waiting, $values['service'], (string) ($values['priority'] ?? ''), (int) $booking['start_at'], $now, $grace);
    }

    return array('error' => $error, 'day' => $day, 'letter' => $letter, 'ahead' => $ahead, 'booking' => $booking);
}

/**
 * The notice bits a new number is written with: the "ahead" bit when few
 * stand ahead already, so the "taken" notice is the only one. Not for a
 * booking taken before its time: it stands at the booked time and the
 * walk-ins taken until then stand before it, so it is told when the line
 * comes close. Pure.
 *
 * @param int $ahead         people ahead at the take
 * @param int $setting       tell when this many are ahead
 * @param int $booking_at    the booked time, 0 for a walk-in
 * @param int $now
 * @param int $grace_seconds
 * @return int
 */
function pg_waiting_take_notices($ahead, $setting, $booking_at, $now, $grace_seconds)
{
    if (pg_waiting_order_time(array('joined_at' => (int) $now, 'booking_at' => (int) $booking_at), (int) $grace_seconds) > (int) $now) {
        return 0;
    }

    return pg_waiting_ahead_due((int) $ahead, $setting, 0) ? pg_waiting_notice_bit('ahead') : 0;
}

/**
 * The highest number of a service that the next one follows
 * (pg_waiting_next_count()), 0 when it starts at 001: a new number and one
 * sent here from another service both ask it.
 *
 * @param array  $place   pg_waiting_place_get()
 * @param string $service
 * @param int    $now
 * @param int    $own_day the day the number is written with, 0 for the place's
 * @return int
 */
function pg_waiting_last_number($place, $service, $now, $own_day = 0)
{
    return (int) db_value("SELECT MAX(number) FROM waiting_tickets WHERE place_id = '" . (int) $place['id'] . "' AND service = '" . e((string) $service) . "' AND "
        . pg_waiting_counted_days_sql(pg_waiting_place_queue_days($place, $now), $own_day));
}

/** Seconds a new number waits for another one of the place to be written. */
const PG_WAITING_TAKE_LOCK_WAIT = 10;

/**
 * The name of the lock a place's new numbers are given under: one for the
 * place, whatever the day, so two people pressing at the stroke of midnight
 * do not get the same number. GET_LOCK names belong to the whole database
 * server, so the name carries the database. Pure.
 *
 * @param string $database
 * @param int    $place_id
 * @return string at most 64 characters
 */
function pg_waiting_take_lock_name($database, $place_id)
{
    return 'pg_waiting_take_' . md5((string) $database . ':' . (int) $place_id);
}

/**
 * A new number at a place, when the way is open and the hours, the daily
 * cap and the closing time allow it. A place gives its numbers one at a
 * time, so people pressing together do not pass the cap and a booking gets
 * one number. Its "taken" notice is sent after the lock is let go. With "I have a
 * booking" the day's booking made with the phone or e-mail is named on
 * the number, which then stands at the booked time within the grace
 * window; a person with a booking is held back only by the hours, never
 * by the daily cap or the closing estimate.
 *
 * @param array    $place  pg_waiting_place_get()
 * @param array    $values pg_waiting_join_input() values
 * @param string   $way    qr, site, kiosk or staff
 * @param int|null $now
 * @return array ok, error (pg_waiting_join_refusal() code or 'way', 'booking', 'write'), id, token, number
 */
function pg_waiting_take($place, $values, $way, $now = null)
{
    $lock = "'" . e(pg_waiting_take_lock_name(DB_DATABASE, $place['id'])) . "'";

    if ((int) db_value("SELECT GET_LOCK(" . $lock . ", " . PG_WAITING_TAKE_LOCK_WAIT . ")") !== 1) {
        return array('ok' => false, 'error' => 'write', 'id' => 0, 'token' => '', 'number' => '');
    }

    // The clock is read once it is this number's turn, so the numbers of a
    // place follow each other over midnight too.
    $taken = pg_waiting_take_write($place, $values, $way, ($now === null) ? time() : (int) $now);
    db_value("SELECT RELEASE_LOCK(" . $lock . ")");

    $ahead = $taken['ahead'];
    unset($taken['ahead']);

    $ticket = $taken['ok'] ? db_item("SELECT * FROM waiting_tickets WHERE id = '" . (int) $taken['id'] . "'") : null;

    if ($ticket) {
        pg_waiting_notify($ticket, $place, 'taken', array('ahead' => $ahead));
        pg_announce('queue.joined', pg_waiting_event_payload($ticket, $place, ''));
    }

    return $taken;
}

/**
 * Checks and writes a new number, under pg_waiting_take()'s lock. The count
 * is the service's last plus one (pg_waiting_last_number()); a number
 * moved here from another service meanwhile meets it on the unique key and it takes the next count.
 *
 * @param array  $place
 * @param array  $values
 * @param string $way
 * @param int    $now
 * @return array as pg_waiting_take(), with ahead: the people before it
 */
function pg_waiting_take_write($place, $values, $way, $now)
{
    $result = array('ok' => false, 'error' => 'way', 'id' => 0, 'token' => '', 'number' => '', 'ahead' => 0);
    $check = pg_waiting_take_check($place, $values, $way, $now);

    if ($check['error'] !== '') {
        $result['error'] = $check['error'];
        return $result;
    }

    $day = $check['day'];
    $letter = $check['letter'];
    $booking = $check['booking'];
    $ahead = $check['ahead'];

    $notices = pg_waiting_take_notices($ahead, $place['settings']['notices']['ahead'], $booking ? (int) $booking['start_at'] : 0, $now, (int) $place['settings']['grace_minutes'] * 60);

    $written = false;

    for ($try = 0; $try < 5; $try++) {
        $count = pg_waiting_next_count(pg_waiting_last_number($place, $values['service'], $now));
        $written = db_q("INSERT INTO waiting_tickets (place_id, service, letter, day, number, state, source, priority, booking_id, booking_at, party_size, notices, joined_at, name, phone, email) VALUES (?, ?, ?, ?, ?, 'waiting', ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)", array(
            (int) $place['id'], $values['service'], $letter, $day, $count, $way, (string) ($values['priority'] ?? ''), $booking ? (int) $booking['id'] : 0, $booking ? (int) $booking['start_at'] : 0,
            (int) $values['party_size'], $notices, $now, $values['name'], $values['phone'], $values['email'],
        ));

        if ($written !== false) {
            break;
        }
    }

    if ($written === false) {
        $result['error'] = 'write';
        return $result;
    }

    $id = (int) mysqli_insert_id(db::$con);
    $token = pg_waiting_ticket_token($id, $now, pg_booking_key());
    db_q("UPDATE waiting_tickets SET token_hash = ? WHERE id = ?", array(hash('sha256', $token), $id));

    return array('ok' => true, 'error' => '', 'id' => $id, 'token' => $token, 'number' => pg_waiting_number($letter, $count), 'ahead' => $ahead);
}

/**
 * A number by its link: the id and a token matching its stored hash; null
 * otherwise, and once its personal fields were cleared.
 *
 * @param mixed $id
 * @param mixed $token
 * @return array|null the row
 */
function pg_waiting_ticket_find($id, $token)
{
    if (!is_scalar($id) || !is_scalar($token) || ((int) $id <= 0) || (pg_encryption_key_own() === '')) {
        return null;
    }

    $row = db_item("SELECT * FROM waiting_tickets WHERE id = '" . (int) $id . "'");

    return ($row && pg_waiting_ticket_token_valid((string) $token, (string) $row['token_hash'])) ? $row : null;
}

/**
 * Where a number stands now, as the person's page shows it: its number,
 * the people ahead and the estimate while it waits, the desk once called.
 *
 * @param array    $ticket the row
 * @param array    $place
 * @param int|null $now
 * @return array number, place, plus pg_waiting_status_view()
 */
function pg_waiting_ticket_status($ticket, $place, $now = null)
{
    $now = ($now === null) ? time() : (int) $now;
    $state = (string) $ticket['state'];
    $ahead = null;
    $minutes = null;
    $desk = '';

    $days = pg_waiting_place_queue_days($place, $now);

    // A number left waiting when the place closed is no longer called.
    if (($state === 'waiting') && !in_array((int) $ticket['day'], $days, true)) {
        $state = 'left';
    }

    if ($state === 'waiting') {
        $ahead = pg_waiting_ahead(pg_waiting_place_waiting($ticket['place_id'], $days), $ticket['id'], (int) $place['settings']['grace_minutes'] * 60);
        $minutes = pg_waiting_estimate_minutes(pg_waiting_estimate($place, $ticket['service'], (int) $ahead, $now));
    } elseif ($state === 'called') {
        $desk = (string) db_value("SELECT name FROM waiting_desks WHERE id = '" . (int) $ticket['desk_id'] . "'");
    }

    return array(
        'number' => pg_waiting_number($ticket['letter'], $ticket['number']),
        'place'  => (string) $place['name'],
        'note'   => pg_waiting_ticket_note($state, $ticket),
        'on_way' => pg_waiting_on_way_offered(array('state' => $state) + $ticket),
    ) + pg_waiting_status_view($state, $ahead, $minutes, $desk);
}

/**
 * The note under a waiting number moved back by Not here. Not here keeps
 * the moment of the move as its call time; Send to another service clears
 * it, and the number then waits in the other service as any other. Pure.
 *
 * @param string $state  the state as the page shows it
 * @param array  $ticket moved_back, called_at
 * @return string
 */
function pg_waiting_ticket_note($state, $ticket)
{
    if (($state !== 'waiting') || empty($ticket['moved_back']) || ((int) ($ticket['called_at'] ?? 0) <= 0)) {
        return '';
    }

    return lang('You were not here when called, so you wait again, once.');
}

/**
 * "Leave the queue": a waiting number leaves; those behind it in its
 * service may now be few enough ahead to be told.
 *
 * @param array    $ticket
 * @param array    $place
 * @param int|null $now
 * @return bool whether it left now
 */
function pg_waiting_leave($ticket, $place, $now = null)
{
    $now = ($now === null) ? time() : (int) $now;

    if ((db_q("UPDATE waiting_tickets SET state = 'left', done_at = ? WHERE id = ? AND state = 'waiting'", array($now, (int) $ticket['id'])) === false)
        || (mysqli_affected_rows(db::$con) < 1)) {
        return false;
    }

    pg_waiting_notify_ahead($place, $ticket['service'], $now);

    return true;
}

/**
 * Tells the numbers of a service that have come within the place's
 * "tell when N are ahead" and were not told yet. Called after the line
 * moves: a number left, and from the desk when it calls.
 *
 * @param array    $place
 * @param string   $service
 * @param int|null $now
 * @return int the numbers told
 */
function pg_waiting_notify_ahead($place, $service, $now = null)
{
    $now = ($now === null) ? time() : (int) $now;
    $waiting = pg_waiting_place_waiting($place['id'], pg_waiting_place_queue_days($place, $now));
    $grace = (int) $place['settings']['grace_minutes'] * 60;
    $told = 0;

    foreach ($waiting as $row) {
        if ($row['service'] !== $service) {
            continue;
        }

        $ahead = pg_waiting_ahead($waiting, $row['id'], $grace);

        if (pg_waiting_ahead_due($ahead, $place['settings']['notices']['ahead'], $row['notices'])) {
            $ticket = db_item("SELECT * FROM waiting_tickets WHERE id = '" . (int) $row['id'] . "'");
            $told += ($ticket && pg_waiting_notify($ticket, $place, 'ahead', array('ahead' => $ahead))) ? 1 : 0;
        }
    }

    return $told;
}

/**
 * Sends one notice of a number, once: its bit is claimed first with one
 * conditional UPDATE, so two requests never send it twice. The roads of
 * pg_waiting_notice_roads() are tried in turn until one takes the message:
 * one refused before it is handed over, whatever the reason, falls to the
 * next, and one that was taken and fails later sends no second. Quiet:
 * nothing set up sends nothing.
 *
 * @param array  $ticket the row
 * @param array  $place
 * @param string $kind   taken, ahead or called
 * @param array  $extra  ahead, desk
 * @return bool whether a message was queued
 */
function pg_waiting_notify($ticket, $place, $kind, $extra = array())
{
    $notices = $place['settings']['notices'];
    $roads = pg_waiting_notice_roads($notices, $ticket['phone'], $ticket['email']);
    $bit = pg_waiting_notice_bit($kind);

    if (!$roads || ($bit === 0)) {
        return false;
    }

    // Mirrors pg_waiting_notice_due() in SQL, so two requests claim it once.
    if ((db_q("UPDATE waiting_tickets SET notices = notices | ? WHERE id = ? AND (notices & ?) = 0", array($bit, (int) $ticket['id'], $bit)) === false)
        || (mysqli_affected_rows(db::$con) < 1)) {
        return false;
    }

    $values = array(
        'place'  => (string) $place['name'],
        'number' => pg_waiting_number($ticket['letter'], $ticket['number']),
        'desk'   => (string) ($extra['desk'] ?? ''),
        'ahead'  => (string) (int) ($extra['ahead'] ?? 0),
        'link'   => pg_waiting_ticket_link(pg_waiting_page_url(), $ticket['id'], pg_waiting_ticket_token($ticket['id'], $ticket['joined_at'], pg_booking_key())),
    );
    // Only taking a number is the person's own request; the desk, or whoever
    // left the queue, makes the others.
    $text = pg_site_lang(function () use ($kind, $notices, $values) {
        return pg_waiting_notice_text($kind, $notices['texts'][$kind] ?? '', $values);
    }, $kind === 'taken');
    $reference = pg_waiting_notice_reference($ticket, $kind);

    foreach ($roads as $road) {
        if ($road === 'whatsapp') {
            $taken = pg_whatsapp_message_queue('queue_' . $kind, pg_sms_dial($ticket['phone']), $values, $reference);
        } elseif ($road === 'sms') {
            // A number the provider does not text is not queued: only the
            // general job would find it refused, too late for the next road.
            $taken = pg_sms_reachable((string) $ticket['phone'], pg_sms_provider()) && pg_sms_enqueue(pg_sms_dial($ticket['phone']), $text, 'queue', array('reference' => $reference, 'expires_at' => time() + PG_WAITING_NOTICE_EXPIRES))['ok'];
        } else {
            $taken = email(array(
                'to'                 => (string) $ticket['email'],
                'from_name'          => defined('ORGANIZATION_NAME') ? ORGANIZATION_NAME : '',
                'from_email_address' => defined('EMAIL_ADDRESS') ? EMAIL_ADDRESS : '',
                'subject'            => $values['place'] . ': ' . $values['number'],
                'body'               => $text,
                'queue'              => true,
            ));
        }

        if ($taken) {
            return true;
        }
    }

    return false;
}

/**
 * Whether this address took too many numbers lately: 10 in 10 minutes. A
 * refusal is logged as the firewall's other limits are.
 *
 * @return int seconds to wait, 0 when it may take one
 */
function pg_waiting_throttled()
{
    if (!function_exists('waf_rate_exceeded') || !function_exists('waf_client_ip') || !function_exists('waf_ip_subject')) {
        return 0;
    }

    $ip = (string) waf_client_ip();

    if (($ip === '') || (function_exists('waf_ip_is_counted') && !waf_ip_is_counted($ip)) || !waf_rate_exceeded(waf_ip_subject($ip), 'queue_take', 10, 600)) {
        return 0;
    }

    if (function_exists('waf_log_event') && isset(db::$con) && db::$con) {
        waf_log_event('rate', 'rate-queue-take', 'rate', 5, 'queue.php', '10/10min');
    }

    if (function_exists('waf_text_log')) {
        waf_text_log('DENY', $ip, array('status' => 429, 'rule' => 'rate-queue-take'));
    }

    return 600;
}

/**
 * What a queue event (queue.joined, queue.called, queue.served,
 * queue.no_show) carries: the number with its place, service and desk by
 * name, the person's own fields and the times in UTC. Never the link's
 * token. Pure.
 *
 * @param array  $ticket the row
 * @param array  $place  pg_waiting_place_get()
 * @param string $desk   the desk's name, '' for none
 * @return array
 */
function pg_waiting_event_payload($ticket, $place, $desk)
{
    $service_name = '';

    foreach ((array) ($place['services'] ?? array()) as $item) {
        if ((string) $item['key'] === (string) $ticket['service']) {
            $service_name = (string) $item['name'];
        }
    }

    $iso = function ($time) {
        return ((int) $time > 0) ? gmdate('Y-m-d\TH:i:s\Z', (int) $time) : null;
    };

    return array(
        'id'            => (int) $ticket['id'],
        'place_id'      => (int) $ticket['place_id'],
        'place_name'    => (string) ($place['name'] ?? ''),
        'service'       => (string) $ticket['service'],
        'service_name'  => $service_name,
        'number'        => pg_waiting_number($ticket['letter'], $ticket['number']),
        'state'         => (string) $ticket['state'],
        'source'        => (string) $ticket['source'],
        'priority'      => (string) $ticket['priority'],
        'party_size'    => (int) $ticket['party_size'],
        'booking_id'    => (int) $ticket['booking_id'],
        'desk_id'       => (int) $ticket['desk_id'],
        'desk_name'     => (string) $desk,
        'staff_user_id' => (int) $ticket['staff_user_id'],
        'contact_id'    => (int) $ticket['contact_id'],
        'name'          => (string) $ticket['name'],
        'phone'         => (string) $ticket['phone'],
        'email'         => (string) $ticket['email'],
        'joined_at'     => $iso($ticket['joined_at']),
        'called_at'     => $iso($ticket['called_at']),
        'done_at'       => $iso($ticket['done_at']),
    );
}

/**
 * A number as it stands now, with its place and the name of its desk, for
 * an event: read again after the move, so the event carries the written
 * state. Null when the number or its place is gone.
 *
 * @param int $id
 * @return array|null ticket, place, desk
 */
function pg_waiting_event_facts($id)
{
    $ticket = db_item("SELECT * FROM waiting_tickets WHERE id = '" . (int) $id . "'");
    $place = $ticket ? pg_waiting_place_get($ticket['place_id']) : null;

    if (!$ticket || !$place) {
        return null;
    }

    $desk = ((int) $ticket['desk_id'] > 0) ? (string) db_value("SELECT name FROM waiting_desks WHERE id = '" . (int) $ticket['desk_id'] . "'") : '';

    return array('ticket' => $ticket, 'place' => $place, 'desk' => $desk);
}
