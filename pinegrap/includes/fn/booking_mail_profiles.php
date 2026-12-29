<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The four e-mails a customer gets about a booking (confirmed, reminder,
 * moved, cancelled) as campaign profiles a site is given once.
 * pg_booking_mail_profile_ensure() is the one function that makes them:
 * Publish calls it for all four, the first moved or cancelled booking for
 * its own, the button in Settings > Bookings > Messages for the reminder.
 * The actions a site was given a profile of, or deleted its profile of, are
 * remembered in config_text 'booking_mail_profiles', a comma list: one
 * switched off or deleted is not made again.
 *
 * The built-in words follow the reader's language for as long as the stored
 * profile still holds them (pg_booking_mail_words_read()).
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
 * The built-in subject and plain-text body of a booking action's e-mail, in
 * the language spoken now. The staff member's, the room's and the place's
 * lines, the meeting address and the link drop out when the booking has none.
 * Pure but for lang().
 *
 * @param string $action   one of pg_booking_mail_actions()
 * @param bool   $resource false gives the text without the room's line, as
 *                         profiles made before it hold it
 * @return array subject, body
 */
function pg_booking_mail_words($action, $resource = true)
{
    $what = array('^^booking_service^^, ^^booking_date^^');
    $words = array(
        'booking_confirmed'   => array(
            lang(array('string' => 'Your appointment is booked: {var:1}', 'vars' => $what)),
            lang('Your appointment is booked.')),
        'booking_reminder'    => array(
            lang(array('string' => 'A reminder of your appointment: {var:1}', 'vars' => $what)),
            lang('This is a reminder of your appointment.')),
        'booking_rescheduled' => array(
            lang(array('string' => 'Your appointment has been moved: {var:1}', 'vars' => $what)),
            lang('Your appointment has been moved.')),
        'booking_cancelled'   => array(
            lang(array('string' => 'Your appointment has been cancelled: {var:1}', 'vars' => $what)),
            lang('Your appointment has been cancelled.')),
    );
    $line = function ($label, $field) {
        return $label . ': ^^' . $field . '^^';
    };
    $optional = function ($text) {
        return '[[' . "\n" . $text . '||]]';
    };

    return array(
        'subject' => $words[$action][0],
        'body'    => lang(array('string' => 'Hello {var:1},', 'vars' => array('^^booking_name^^'))) . "\n\n"
            . $words[$action][1] . "\n\n"
            . $line(lang('Appointment'), 'booking_service')
            . $optional($line(lang('Staff member'), 'booking_staff'))
            // A cancelled booking has no room.
            . (($resource && ($action !== 'booking_cancelled')) ? $optional($line(lang('Room or device'), 'booking_resource')) : '')
            . "\n" . $line(lang('Date'), 'booking_date')
            . "\n" . $line(lang('Time'), 'booking_time') . ' (^^booking_zone^^)'
            . $optional($line(lang('Place'), 'booking_place'))
            . $optional($line(lang('Meeting address'), 'booking_meeting_url'))
            // A cancelled booking has no link.
            . (($action === 'booking_cancelled') ? '' : '[[' . "\n\n" . $line(lang('Change or cancel your booking'), 'booking_manage_url') . '||]]'),
    );
}

/**
 * The built-in subjects in English, by action: the texts lang() is called
 * with in pg_booking_mail_words().
 *
 * @return string[]
 */
function pg_booking_mail_subject_texts()
{
    return array(
        'booking_confirmed'   => 'Your appointment is booked: {var:1}',
        'booking_reminder'    => 'A reminder of your appointment: {var:1}',
        'booking_rescheduled' => 'Your appointment has been moved: {var:1}',
        'booking_cancelled'   => 'Your appointment has been cancelled: {var:1}',
    );
}

/**
 * A booking's profile with the words its reader is written to: while it
 * still holds the built-in subject and body of one language, those of the
 * language spoken now. A text the site wrote is given back as it is.
 *
 * @param string $action
 * @param array  $profile subject, format, body and whatever else it carries
 * @return array the profile
 */
function pg_booking_mail_words_read($action, array $profile)
{
    $texts = pg_booking_mail_subject_texts();

    if (!isset($texts[$action]) || ((string) $profile['format'] !== 'plain_text')) {
        return $profile;
    }

    // The form stores a textarea's line ends.
    $body = trim(str_replace("\r\n", "\n", (string) $profile['body']));

    // The subject costs one line of each language; only the language it is
    // written in is then read whole.
    foreach (array_unique(array_merge(array('en'), array_keys(pg_software_languages()))) as $code) {
        if (trim((string) $profile['subject']) !== str_replace('{var:1}', '^^booking_service^^, ^^booking_date^^', pg_lang_wording($texts[$action], $code))) {
            continue;
        }

        $stored = pg_tr_hold_language($code, function () use ($action) {
            return array(trim(pg_booking_mail_words($action)['body']), trim(pg_booking_mail_words($action, false)['body']));
        });

        if (in_array($body, $stored, true)) {
            return pg_booking_mail_words($action) + $profile;
        }
    }

    return $profile;
}

/**
 * The language a booking e-mail's built-in subject was written in, among
 * some languages: a cancelled booking's text has no link that names it.
 *
 * @param string   $action
 * @param string   $subject as it was sent
 * @param string[] $codes
 * @return string '' for none of them
 */
function pg_booking_mail_subject_language($action, $subject, $codes)
{
    $text = (string) (pg_booking_mail_subject_texts()[$action] ?? '');

    if ($text === '') {
        return '';
    }

    foreach ($codes as $code) {
        $wording = pg_lang_wording($text, $code);

        // A language without a wording of its own answers in English.
        if (($code !== 'en') && ($wording === $text)) {
            continue;
        }

        if (preg_match('/^' . str_replace(preg_quote('{var:1}', '/'), '.+', preg_quote($wording, '/')) . '$/us', trim((string) $subject)) === 1) {
            return (string) $code;
        }
    }

    return '';
}

/**
 * The campaign profile of a booking action, column => value for
 * pg_email_campaign_profile_save(): plain text, on, not commercial, sent as
 * soon as the action happens, from the site's name and address, with no
 * blind copy. Its name and its words are in the site's own language: the
 * request that makes it is often a customer's page in another one. Pure but
 * for the languages.
 *
 * @param string $action
 * @param string $from_name
 * @param string $email_address
 * @return array
 */
function pg_booking_mail_profile($action, $from_name, $email_address)
{
    $email_address = trim((string) $email_address);
    $words = pg_site_lang(function () use ($action) {
        return pg_booking_mail_words($action) + array('name' => pg_booking_mail_names()[$action]);
    });

    return array(
        'name'                => $words['name'],
        'enabled'             => '1',
        'action'              => $action,
        'action_item_id'      => '0',
        'subject'             => $words['subject'],
        'format'              => 'plain_text',
        'body'                => $words['body'],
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
 * The booking actions by the names the panel gives them, in the order the
 * campaign profile form lists them.
 *
 * @return string[]
 */
function pg_booking_mail_names()
{
    return array(
        'booking_confirmed'   => lang('Booking Confirmed'),
        'booking_reminder'    => lang('Booking Reminder'),
        'booking_rescheduled' => lang('Booking Rescheduled'),
        'booking_cancelled'   => lang('Booking Cancelled'),
    );
}

/**
 * The actions this site was given a profile of or deleted its profile of,
 * read past the request's cache: another request may have written it since.
 *
 * @return string[]
 */
function pg_booking_mail_profiles_made()
{
    return pg_schema_has('config_text')
        ? array_values(array_filter(explode(',', (string) db_value("SELECT value FROM config_text WHERE name = 'booking_mail_profiles'")), 'strlen'))
        : array();
}

/**
 * Remembers that a site had its profile of a booking action.
 *
 * @param string $action
 * @return bool whether it is remembered
 */
function pg_booking_mail_profile_remember($action)
{
    // Another action may be written at the same moment.
    for ($try = 0; $try < 3; $try++) {
        $made = pg_booking_mail_profiles_made();

        if (in_array($action, $made, true)) {
            return true;
        }

        if (pg_config_text_claim('booking_mail_profiles', implode(',', $made), implode(',', array_merge($made, array($action))))) {
            return true;
        }
    }

    return false;
}

/**
 * Whether the site would be given its profile of a booking action now: it
 * has none, on or off, never had one, has an address to send from, and no
 * live flow mails the customer of the event already.
 *
 * @param string $action
 * @param bool   $asked somebody pressed the button for it: one deleted
 *                      before does not count
 * @return bool
 */
function pg_booking_mail_profile_due($action, $asked = false)
{
    if (!in_array($action, pg_booking_mail_actions(), true) || !pg_booking_ready() || !pg_schema_has('config_text')
        || db_value("SELECT 1 FROM email_campaign_profiles WHERE action = '" . e($action) . "' LIMIT 1")) {
        return false;
    }

    // A site without an address of its own has nobody to send from.
    return $asked || (!in_array($action, pg_booking_mail_profiles_made(), true)
        && db_value("SELECT 1 FROM config WHERE email_address != '' LIMIT 1") && !pg_booking_flow_mails($action));
}

/**
 * Whether a live flow mails the customer of a booking action. A reminder has
 * no event a flow starts on.
 *
 * @param string $action
 * @return bool
 */
function pg_booking_flow_mails($action)
{
    if ($action === 'booking_reminder') {
        return false;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_ship_mark.php');

    return pg_event_flow_mails(str_replace('booking_', 'booking.', $action));
}

/**
 * Makes sure the site was given its profile of a booking action, once. Two
 * requests at one moment make one: the second waits for the first and then
 * finds its profile.
 *
 * @param string $action  one of pg_booking_mail_actions()
 * @param int    $user_id who made it, 0 for the software
 * @param bool   $asked   pg_booking_mail_profile_due()
 * @return int the id of the profile made now, 0 for none
 */
function pg_booking_mail_profile_ensure($action, $user_id = 0, $asked = false)
{
    if (!pg_booking_mail_profile_due($action, $asked)) {
        return 0;
    }

    $lock = pg_booking_lock_name(0) . '_mail';

    if ((int) db_value("SELECT GET_LOCK('" . e($lock) . "', 10)") !== 1) {
        return 0;
    }

    try {
        if (!pg_booking_mail_profile_due($action, $asked)) {
            return 0;
        }

        $config = (array) db_item("SELECT organization_name, email_address FROM config LIMIT 1");
        $profile = pg_booking_mail_profile($action, $config['organization_name'] ?? '', $config['email_address'] ?? '');

        // Without a sender nothing would go out; without the note a deleted
        // profile would come back.
        if (($profile['from_email_address'] === '') || !pg_booking_mail_profile_remember($action)) {
            return 0;
        }

        for ($name = $profile['name'], $number = 2; pg_email_campaign_profile_name_taken($profile['name']); $number++) {
            $profile['name'] = $name . ' (' . $number . ')';
        }

        $id = (int) pg_email_campaign_profile_save(0, $profile, (int) $user_id);

        if ($id <= 0) {
            pg_config_text_save('booking_mail_profiles', implode(',', array_diff(pg_booking_mail_profiles_made(), array($action))));

            return 0;
        }

        log_activity(pg_log_lang(array('string' => 'the campaign profile "{var:1}" was made for the e-mails about bookings', 'vars' => array($profile['name']))));

        return $id;
    } finally {
        db_value("SELECT RELEASE_LOCK('" . e($lock) . "')");
    }
}

/**
 * Whether one of a booking action's switched-on profiles writes to a
 * customer (pure): a plain text or a page that still exists, and a
 * commercial one only to somebody who did not opt out.
 *
 * @param array[]  $profiles format, page_name, purpose
 * @param callable $opted_in () => bool, asked only when it matters
 * @return bool
 */
function pg_booking_mail_profiles_reach($profiles, callable $opted_in)
{
    $commercial = false;

    foreach ((array) $profiles as $profile) {
        if (((string) $profile['format'] !== 'plain_text') && ($profile['page_name'] === null)) {
            continue;
        }

        if ((string) $profile['purpose'] !== 'commercial') {
            return true;
        }

        $commercial = true;
    }

    return $commercial && $opted_in();
}

/**
 * Whether an e-mail of a booking action goes to a customer of this site: by
 * a profile it has, or by the one it is given with the first moved or
 * cancelled booking.
 *
 * @param string $action
 * @param array  $row a bookings row
 * @return bool
 */
function pg_booking_mail_goes($action, $row)
{
    $profiles = db_items(
        "SELECT p.format, p.purpose, page.page_name
        FROM email_campaign_profiles p
        LEFT JOIN page ON page.page_id = p.page_id
        WHERE (p.enabled = '1') AND (p.action = '" . e($action) . "') AND (p.action_item_id = '0')");

    if ($profiles) {
        return pg_booking_mail_profiles_reach($profiles, function () use ($row) {
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/contact_of_person.php');
            $contact = pg_contact_of_person($row['email'] ?? '', $row['name'] ?? '', (int) ($row['user_id'] ?? 0));

            // Nobody opted out who is no contact (pg_auto_campaigns_write()).
            return ($contact === 0) || ((int) db_value("SELECT opt_in FROM contacts WHERE id = '" . (int) $contact . "'") === 1);
        });
    }

    return in_array($action, array('booking_rescheduled', 'booking_cancelled'), true) && pg_booking_mail_profile_due($action);
}
