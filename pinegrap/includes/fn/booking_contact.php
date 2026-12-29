<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * How a customer reaches the business about a booking, once the booking can
 * no longer be changed online: the one contact the booking page
 * (booking_manage.php), the booking e-mails and the text messages give.
 *
 * Settings › Bookings › Contact for bookings holds an e-mail address and
 * a phone number, both optional (config_text booking_contact, JSON). Without
 * an address there, the reply address of the confirmation's campaign profile
 * stands in, then the site's own. A staff member's address or number is never
 * given.
 *
 * What a message says is asked when it is written, and for an e-mail that
 * waits again when it is sent (campaign_present_text.php): a built-in line
 * that offers "change or cancel" gives the contact instead once the
 * cancellation window has closed. A text the site wrote stays as it is; it
 * can name the contact with ^^booking_contact^^ (e-mail) or ^^contact^^ (SMS).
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
 * The contact as stored or typed, cleaned (pure): what is no address or no
 * number is left empty. The number is kept as it was typed.
 *
 * @param mixed $input email, phone
 * @return array email, phone
 */
function pg_booking_contact_clean($input)
{
    $text = function ($key) use ($input) {
        $value = (is_array($input) && isset($input[$key]) && is_scalar($input[$key])) ? (string) $input[$key] : '';

        return trim((string) preg_replace('/[\s\x00-\x1F\x7F]+/u', ' ', $value));
    };

    $email = $text('email');
    $phone = mb_substr($text('phone'), 0, 40, 'UTF-8');

    return array(
        'email' => ((strlen($email) <= 191) && validate_email_address($email)) ? $email : '',
        'phone' => (pg_phone_call_address($phone) !== '') ? $phone : '',
    );
}

/**
 * The boxes of the settings card as posted (pure but for lang()): a box that
 * holds something the cleaning would drop is refused.
 *
 * @param mixed $email
 * @param mixed $phone
 * @return array contact => pg_booking_contact_clean(), errors => key => message
 */
function pg_booking_contact_posted($email, $phone)
{
    $contact = pg_booking_contact_clean(array('email' => $email, 'phone' => $phone));
    $errors = array();

    if (($contact['email'] === '') && is_scalar($email) && (trim((string) $email) !== '')) {
        $errors['email'] = lang('Type a valid e-mail address.');
    }

    if (($contact['phone'] === '') && is_scalar($phone) && (trim((string) $phone) !== '')) {
        $errors['phone'] = lang('Type a phone number of at least three digits.');
    }

    return array('contact' => $contact, 'errors' => $errors);
}

/**
 * The contact set in Settings › Bookings.
 *
 * @return array email, phone; '' for a box left empty
 */
function pg_booking_contact_settings()
{
    $stored = json_decode(function_exists('pg_config_text') ? pg_config_text('booking_contact') : '', true);

    return pg_booking_contact_clean($stored);
}

/**
 * The contact given to a customer, from what the site holds (pure).
 *
 * @param array  $settings     pg_booking_contact_settings()
 * @param string $reply        the confirmation profile's reply address
 * @param string $site_email   the site's address
 * @param string $organization the organization's name
 * @param string $title        the site's title
 * @param string $host         the site's Hostname
 * @param string $url          the site's address
 * @return array name, email, phone, url
 */
function pg_booking_contact_of($settings, $reply, $site_email, $organization, $title, $host, $url)
{
    $first = function ($values) {
        foreach ($values as $value) {
            if (trim((string) $value) !== '') {
                return trim((string) $value);
            }
        }

        return '';
    };

    return array(
        'name'  => $first(array($organization, $title, $host)),
        'email' => $first(array($settings['email'], validate_email_address(trim((string) $reply)) ? $reply : '', validate_email_address(trim((string) $site_email)) ? $site_email : '')),
        'phone' => (string) $settings['phone'],
        'url'   => (string) $url,
    );
}

/**
 * The contact this site gives a customer about a booking.
 *
 * @return array name, email, phone, url
 */
function pg_booking_contact()
{
    $settings = pg_booking_contact_settings();
    $reply = '';

    if (($settings['email'] === '') && pg_schema_has('email_campaign_profiles')) {
        $reply = (string) db_value("SELECT reply_email_address FROM email_campaign_profiles
            WHERE enabled = '1' AND action = 'booking_confirmed' AND action_item_id = '0' AND reply_email_address <> ''
            ORDER BY id LIMIT 1");
    }

    $host = defined('HOSTNAME_SETTING') ? (string) HOSTNAME_SETTING : '';

    return pg_booking_contact_of(
        $settings,
        $reply,
        defined('EMAIL_ADDRESS') ? EMAIL_ADDRESS : '',
        defined('ORGANIZATION_NAME') ? ORGANIZATION_NAME : '',
        defined('TITLE') ? TITLE : '',
        $host,
        defined('URL_SCHEME') ? URL_SCHEME . $host . PATH : '/'
    );
}

/**
 * The contact in one line of a message (pure): the name and the ways to
 * reach it, else the site's address.
 *
 * @param array $contact pg_booking_contact()
 * @return string
 */
function pg_booking_contact_line($contact)
{
    $ways = array_filter(array($contact['phone'], $contact['email']), 'strlen');

    return trim($contact['name'] . ': ' . ($ways ? implode(', ', $ways) : $contact['url']), ' :');
}

/**
 * The one way a text message gives (pure): the number, else the address.
 *
 * @param array $contact pg_booking_contact()
 * @return string
 */
function pg_booking_contact_way($contact)
{
    return ($contact['phone'] !== '') ? (string) $contact['phone'] : (string) $contact['email'];
}

/**
 * Whether a booking that still stands can no longer be changed by its
 * customer (pure): neither cancelled nor moved on its page. A deposit that
 * awaits a refund is the staff's to settle and says so itself.
 *
 * @param array $row    a bookings row
 * @param array $policy pg_booking_policy()
 * @param int   $now
 * @return bool
 */
function pg_booking_change_closed($row, $policy, $now)
{
    if (!in_array((string) ($row['status'] ?? ''), array('requested', 'confirmed'), true)) {
        return false;
    }

    $rights = pg_booking_manage_rights($row, $policy, $now);

    return !$rights['cancel'] && !$rights['reschedule'] && !$rights['refund'];
}

/**
 * The plain-text body of a booking's e-mail before its fields are filled
 * (pure but for the language files): once nothing can be changed online, the
 * built-in line that offers it names the page only and the contact follows,
 * in the language the line was stored in. The built-in cancellation line is
 * followed by what became of the booking's unpaid order. Every other text is
 * given back as it is.
 *
 * @param string $body        the profile's
 * @param bool   $closed      pg_booking_change_closed()
 * @param array  $contact     pg_booking_contact()
 * @param bool   $order_ended pg_booking_cancel_order_ended()
 * @return string
 */
function pg_booking_mail_body($body, $closed, $contact, $order_ended = false)
{
    $body = (string) $body;
    $languages = array_unique(array_merge(array('en'), array_keys(pg_software_languages())));

    if ($order_ended) {
        foreach ($languages as $code) {
            $line = pg_lang_wording('Your appointment has been cancelled.', $code);

            if (strpos($body, $line) !== false) {
                $body = str_replace($line, $line . ' ' . pg_lang_wording('Its unpaid order was cancelled too.', $code), $body);
                break;
            }
        }
    }

    $field = ': ^^booking_manage_url^^';

    if (!$closed || (strpos($body, $field) === false)) {
        return $body;
    }

    // The contact stands inside a conditional: its text must not close it or
    // name a field.
    $line = str_replace(array('^^', '[[', ']]', '||'), ' ', pg_booking_contact_line($contact));

    foreach ($languages as $code) {
        $offer = pg_lang_wording('Change or cancel your booking', $code) . $field;

        if (strpos($body, $offer) !== false) {
            return str_replace($offer, pg_lang_wording('Your booking', $code) . $field . "\n"
                . pg_lang_wording('This booking can no longer be changed online. To change or cancel it, get in touch with us.', $code) . "\n" . $line, $body);
        }
    }

    return $body;
}

/**
 * The link of a built-in text message (pure but for lang()): followed by how
 * to reach the business once nothing can be changed online. One way only,
 * the number first: each character is paid for.
 *
 * @param string $url
 * @param bool   $closed  pg_booking_change_closed()
 * @param array  $contact pg_booking_contact()
 * @return string
 */
function pg_booking_sms_manage($url, $closed, $contact)
{
    $way = pg_booking_contact_way($contact);

    return ($closed && ($way !== '')) ? trim($url . ' ' . lang(array('string' => 'To change it: {var:1}', 'vars' => array($way)))) : (string) $url;
}

/**
 * The contact on the booking page (pure but for lang()): the name, the number
 * as a link that dials, the address as a link that writes about this
 * booking, and the site.
 *
 * @param array  $contact pg_booking_contact()
 * @param string $service the booking's service, '' for no booking to name
 * @param string $day     its day, the month as a word: the shop reads the subject
 * @return string HTML
 */
function pg_booking_contact_html($contact, $service = '', $day = '')
{
    $line = function ($icon, $href, $text) {
        return '<li class="d-flex align-items-baseline gap-3 mb-3"><i class="bi ' . $icon . ' fg-secondary" aria-hidden="true"></i>'
            . '<a class="text-break" href="' . h($href) . '">' . $text . '</a></li>';
    };

    $html = '';

    if ($contact['phone'] !== '') {
        // A number reads from left to right in every script.
        $html .= $line('bi-telephone', pg_phone_call_address($contact['phone']), '<bdi dir="ltr">' . h($contact['phone']) . '</bdi>');
    }

    if ($contact['email'] !== '') {
        $about = implode(', ', array_filter(array(trim((string) $service), trim((string) $day)), 'strlen'));
        $subject = ($about !== '') ? '?subject=' . rawurlencode(lang(array('string' => 'Booking: {var:1}', 'vars' => array($about)))) : '';
        $html .= $line('bi-envelope', 'mailto:' . str_replace('%40', '@', rawurlencode($contact['email'])) . $subject, h($contact['email']));
    }

    return '<div class="mb-12">' . (($contact['name'] !== '') ? '<p class="fw-semibold mb-3">' . h($contact['name']) . '</p>' : '')
        . '<ul class="list-unstyled mb-0">' . $html . $line('bi-box-arrow-right', $contact['url'], h(lang('Visit the site'))) . '</ul></div>';
}
