<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Text messages (SMS) through the site's own provider account.
 *
 * One function sends, whatever the provider: pg_sms_send($to, $text, $kind).
 * The provider is a driver under includes/sms/<key>.php, listed in
 * pg_sms_providers(), with two functions: pg_sms_<key>_send() and
 * pg_sms_<key>_senders(). A driver is loaded only when a message or a check
 * needs it.
 *
 * The account is kept in connect_apps under 'sms_<key>', like the carriers'
 * API applications: the user code or API key as client_id, the password or
 * API secret sealed with the site's key and never drawn back into a form, the
 * sender name among the options and the Communication settings' switch as
 * enabled. A provider added later needs no schema change: its definition
 * names its two account fields as the settings card shows them.
 *
 * Every message has a kind. Transactional kinds (an order, a shipment, a
 * sign-in code, a reminder, the one back-in-stock notice a customer asked
 * for) go out as informational messages and carry no promotion text. A
 * marketing message goes only to a number whose owner said yes to marketing
 * SMS here (consent_log channel sms) and neither here nor in İYS said no,
 * and only once the sender identity (trade name or MERSİS number) is set:
 * the identity and the type label are appended to its text.
 *
 * pg_sms_send() makes the network call itself and waits for the answer, so it
 * belongs in a background job or behind an operator's button (the settings'
 * test message), never in a request a visitor waits on. A request calls
 * pg_sms_enqueue() instead: the message waits in sms_outbox and the general
 * job sends it (pg_sms_queue_run()). A queued message is sent again only when
 * the provider's answer shows it never took it; when the provider may have
 * it (a timeout, a 5xx, a run that stopped while sending) it is left
 * 'uncertain', since a text message sent twice cannot be taken back.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/counter_sale.php');

/**
 * The SMS providers, in the order the settings offer them.
 *
 * Each account has two credentials, kept as user and password whatever the
 * provider calls them: the labels and the card's help text come from here.
 *
 * @return array key => label, file (under includes/sms/), portal,
 *               user_label, password_label, help (the card's line, HTML),
 *               refused_fields
 *               (the provider's refusal code => 'password' or 'user', the
 *               field a refused account check marks; 'user' when not
 *               listed), user_sends (the user code is a sender name too,
 *               listed or not), sender_label, sender_maxlength,
 *               sender_pattern (a regular expression a sender must match, ''
 *               for a sender name of up to sender_maxlength characters),
 *               sender_error (the sentence a sender that does not fit gets),
 *               sender_compact (spaces, dashes, dots and brackets are
 *               dropped from a typed sender, as in a copied phone number)
 */
function pg_sms_providers()
{
    $netgsm = pg_sms_portal_link('Netgsm', 'https://www.netgsm.com.tr/');
    $iletimerkezi = pg_sms_portal_link('İleti Merkezi', 'https://www.iletimerkezi.com/');
    $twilio = pg_sms_portal_link('Twilio', 'https://www.twilio.com/');
    $sender_name = array(
        'sender_label'     => lang('Sender Name'),
        'sender_maxlength' => 11,
        'sender_pattern'   => '',
        'sender_error'     => lang('A sender name has at most 11 characters.'),
        'sender_compact'   => false,
    );

    return array(
        'netgsm' => array(
            'label'          => 'Netgsm',
            'file'           => 'netgsm.php',
            'portal'         => 'https://www.netgsm.com.tr/',
            'user_label'     => lang('User Code'),
            'password_label' => lang('Password'),
            'help'           => lang(array(
                'string' => 'Enter the user code and password of an API user of your {var:1} account, and a sender name approved on it. Saving checks them with {var:1}. To remove the account from this site, switch SMS off and empty the user code.',
                'vars'   => array($netgsm))),
            'refused_fields' => array('30' => 'password'),
            'user_sends'     => true,
        ) + $sender_name,
        'iletimerkezi' => array(
            'label'          => 'İleti Merkezi',
            'file'           => 'iletimerkezi.php',
            'portal'         => 'https://www.iletimerkezi.com/',
            'user_label'     => lang('API Key'),
            'password_label' => lang('API Hash'),
            'help'           => lang(array(
                'string' => 'Enter the API key and API hash of your {var:1} account (Settings › Security › API Access; API access must be allowed there) and a sender name approved on it. Saving checks them with {var:1}. To remove the account from this site, switch SMS off and empty the API key.',
                'vars'   => array($iletimerkezi))),
            'refused_fields' => array('401' => 'password'),
            'user_sends'     => false,
        ) + $sender_name,
        'twilio' => array(
            'label'            => 'Twilio',
            'file'             => 'twilio.php',
            'portal'           => 'https://www.twilio.com/',
            'user_label'       => lang('Account SID'),
            'password_label'   => lang('Auth Token'),
            'help'             => lang(array(
                'string' => 'Enter the Account SID and Auth Token of your {var:1} account (Console › Account Info) and, as the sender, one of its phone numbers in international form (+14155550100) or a Messaging Service SID (MG…). Saving checks them with {var:1}. {var:1} sends to every country its geographic permissions allow; a number typed without a country code is read by the country of the contact, else by that of this site. To remove the account from this site, switch SMS off and empty the Account SID.',
                'vars'   => array($twilio))),
            'refused_fields'   => array('20003' => 'password'),
            'user_sends'       => false,
            'sender_label'     => lang('Sender'),
            'sender_maxlength' => 34,
            'sender_pattern'   => '/^(\+[1-9]\d{6,14}|MG[0-9a-fA-F]{32})$/D',
            'sender_error'     => lang('The sender is a phone number of the Twilio account in international form (+14155550100) or a Messaging Service SID (MG followed by 32 characters).'),
            'sender_compact'   => true,
        ),
    );
}

/**
 * A provider's name linked to its site, for the settings card's help line.
 *
 * @param string $label
 * @param string $portal
 * @return string HTML
 */
function pg_sms_portal_link($label, $portal)
{
    return '<a href="' . h($portal) . '" target="_blank" rel="noopener">' . h($label) . '</a>';
}

/**
 * The field a refused account check marks: the one the provider's code
 * names, otherwise the user code.
 *
 * @param string $provider
 * @param string $code the provider's refusal code
 * @return string 'user' or 'password'
 */
function pg_sms_refused_field($provider, $code)
{
    $definition = pg_sms_provider_definition($provider);
    $fields = ($definition !== null) ? $definition['refused_fields'] : array();

    return (isset($fields[(string) $code]) && ($fields[(string) $code] === 'password')) ? 'password' : 'user';
}

/**
 * @param string $provider
 * @return array|null
 */
function pg_sms_provider_definition($provider)
{
    $providers = pg_sms_providers();

    return (is_string($provider) && isset($providers[$provider])) ? $providers[$provider] : null;
}

/**
 * The connect_apps key a provider's account is kept under. Prefixed, so a
 * provider file added later for a sign-in with the same company does not
 * share it.
 *
 * @param string $provider
 * @return string
 */
function pg_sms_app_key($provider)
{
    return 'sms_' . $provider;
}

/**
 * A provider's account on this site.
 *
 * @param string $provider
 * @return array user, password ('' when none or when the site's key cannot
 *               read it), password_stored, sender, enabled
 */
function pg_sms_app($provider)
{
    $app = function_exists('pg_connect_app') ? pg_connect_app(pg_sms_app_key($provider)) : null;

    if (!is_array($app)) {
        return array(
            'user'            => '',
            'password'        => '',
            'password_stored' => false,
            'sender'          => '',
            'enabled'         => false,
        );
    }

    return array(
        'user'            => (string) $app['client_id'],
        'password'        => (string) $app['client_secret'],
        'password_stored' => (bool) $app['secret_stored'],
        'sender'          => (isset($app['options']['sender']) && is_scalar($app['options']['sender'])) ? (string) $app['options']['sender'] : '',
        'enabled'         => (bool) $app['enabled'],
    );
}

/**
 * Whether an account has everything a message needs.
 *
 * @param array $app pg_sms_app()
 * @return bool
 */
function pg_sms_app_complete($app)
{
    return ($app['user'] !== '') && ($app['password'] !== '') && ($app['sender'] !== '');
}

/**
 * The provider messages go through: the first one switched on with a
 * complete account.
 *
 * @return string provider key, '' when SMS is not set up
 */
function pg_sms_provider()
{
    foreach (array_keys(pg_sms_providers()) as $provider) {
        $app = pg_sms_app($provider);

        if ($app['enabled'] && pg_sms_app_complete($app)) {
            return $provider;
        }
    }

    return '';
}

/**
 * Whether the site can send SMS.
 *
 * @return bool
 */
function pg_sms_ready()
{
    return pg_sms_provider() !== '';
}

/**
 * The kinds of message, and whether each is commercial (İYS checked).
 *
 * @return array kind => commercial
 */
function pg_sms_kinds()
{
    return array(
        'test'      => false,
        'order'     => false,
        'shipping'  => false,
        'otp'       => false,
        'reminder'  => false,
        'stock'     => false,
        'booking'   => false,
        // A flow's Send an SMS box with the purpose info.
        'flow'      => false,
        // A Workspace answer to a customer's own SMS (sms_reply.php).
        'reply'     => false,
        // A service satisfaction survey's link (feedback_answer.php); a
        // commercial survey goes as marketing.
        'feedback'  => false,
        // A walk-in queue number's notices (walk_in_queue_tickets.php): a
        // service message to the phone given for the number.
        'queue'     => false,
        // A volunteer programme's shift call and day-before reminder
        // (volunteer_messages.php): a service message the volunteer turns
        // off on their own page.
        'volunteer' => false,
        'marketing' => true,
    );
}

/**
 * A mobile number as the drivers take it: the international form in digits,
 * without the plus (E.164). A number without a country code is read by the
 * person's own country, else by the site's (pg_sms_site_country());
 * pg_sms_number_read() has the rules.
 *
 * Digits kept in this form are read again only with their plus
 * (pg_sms_dial()): bare, they are a number typed the local way.
 *
 * @param mixed        $input
 * @param string|array $country the person's country as stored (a code or a
 *                              name), or several in the order they count
 *                              (pg_sms_contact_countries()); '' for unknown
 * @return string '' when it is not such a number
 */
function pg_sms_number($input, $country = '')
{
    if (!is_scalar($input) || (trim((string) $input) === '')) {
        return '';
    }

    return pg_sms_number_read($input, pg_sms_country($country), pg_sms_site_country());
}

/**
 * pg_sms_number() with both countries known. Spaces, dashes, dots, slashes,
 * brackets and the invisible marks of a pasted number are dropped
 * (pg_sms_number_separators()). A number with its "+" or "00" keeps its own
 * code. Turkey's own forms (05xx…, 5xx…, 90 5xx…, 90 05xx…) are a Turkish
 * mobile for a Turkish contact, and for every contact of a site in Turkey or
 * of a site whose country is not known; any other number without a code is
 * read by pg_sms_number_local(). A 0 in brackets after the country code
 * ("+44 (0)7911 …") is dialled inside the country only and is no part of the
 * number (pg_sms_number_bracket_zero()). Pure.
 *
 * @param mixed  $input
 * @param string $country the person's country, an ISO code or ''
 * @param string $site    the site's country, an ISO code or ''
 * @return string E.164 digits, '' when it is not a number a text can go to
 */
function pg_sms_number_read($input, $country, $site)
{
    if (!is_scalar($input)) {
        return '';
    }

    $plain = str_replace(pg_sms_number_separators(), '', pg_sms_number_bracket_zero(trim((string) $input)));
    $country = ((string) $country !== '') ? (string) $country : (string) $site;

    if (!preg_match('/^\+?\d+$/D', $plain)) {
        return '';
    }

    if ($plain[0] === '+') {
        $digits = substr($plain, 1);
    } elseif (strpos($plain, '00') === 0) {
        $digits = substr($plain, 2);
    } elseif ((($country === 'TR') || in_array((string) $site, array('', 'TR'), true)) && preg_match('/^(?:900?|0)?(5\d{9})$/', $plain, $match)) {
        $digits = '90' . $match[1];
    } elseif (in_array($country, array('', 'TR'), true)) {
        return '';
    } else {
        $digits = pg_sms_number_local($plain, $country);
    }

    // Turkey: the trunk zero people keep after the country code is dropped,
    // and only a mobile number (5xx) can take a text message.
    if (strpos($digits, '90') === 0) {
        $digits = preg_replace('/^900(?=5)/', '90', $digits);

        return preg_match('/^905\d{9}$/', $digits) ? $digits : '';
    }

    // A country code never starts with 0; E.164 allows fifteen digits.
    return preg_match('/^[1-9]\d{7,14}$/', $digits) ? $digits : '';
}

/**
 * A number without the "(0)" people write between its country code and the
 * rest. A country whose numbers keep their leading 0 (Italy) keeps it. Pure.
 *
 * @param string $text
 * @return string
 */
function pg_sms_number_bracket_zero($text)
{
    if (strpos((string) $text, '(') === false) {
        return (string) $text;
    }

    // The separators but for the brackets, which say where the 0 stands.
    $bare = str_replace(array_diff(pg_sms_number_separators(), array('(', ')')), '', (string) $text);

    if (!preg_match('/^\(?(?:\+|00)([1-9]\d{0,2})\)?\(0\)/D', $bare, $match)) {
        return (string) $text;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/ad_conversions.php');

    foreach (pg_ad_conversion_calling_codes() as $entry) {
        list($code, $trunks) = pg_sms_calling_entry($entry);

        if (($code === $match[1]) && $trunks) {
            return '+' . $code . substr($bare, strlen($match[0]));
        }
    }

    return (string) $text;
}

/**
 * The digits of a number typed the way its country writes it, with the
 * country's calling code: the prefix dialled inside the country (a 0 in most,
 * none in Italy, whose numbers keep theirs) is dropped, and a number that
 * already starts with the code keeps it. The codes are those of
 * pg_ad_conversion_calling_codes(). Pure.
 *
 * @param string $digits  without separators, plus or 00
 * @param string $country an ISO code
 * @return string '' when no such number exists
 */
function pg_sms_number_local($digits, $country)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/ad_conversions.php');

    $digits = (string) $digits;
    $codes = pg_ad_conversion_calling_codes();

    if (!isset($codes[$country])) {
        return '';
    }

    list($code, $trunks) = pg_sms_calling_entry($codes[$country]);

    // North America: always ten digits, none of them starting with 0 or 1.
    if ($code === '1') {
        return preg_match('/^1?([2-9]\d{9})$/D', $digits, $match) ? '1' . $match[1] : '';
    }

    $shortest = pg_sms_number_shortest($code);

    // The longest number written without the code, where such a number can
    // itself begin with the same digits (an Italian 393…, an Indian 91…).
    $longest = array('BR' => 11, 'IN' => 10, 'IR' => 10, 'IT' => 10, 'KZ' => 10, 'MX' => 10, 'RU' => 10, 'VA' => 10);
    $national = $digits;

    if ((strpos($digits, $code) === 0) && (strlen($digits) - strlen($code) >= $shortest) && (strlen($digits) > ($longest[$country] ?? 0))) {
        $national = substr($digits, strlen($code));
        $trunks = in_array('0', $trunks, true) ? array('0') : array();
    }

    foreach ($trunks as $trunk) {
        if (strpos($national, $trunk) === 0) {
            $national = substr($national, strlen($trunk));
            break;
        }
    }

    return (strlen($national) >= $shortest) ? $code . $national : '';
}

/**
 * The fewest digits a whole number has after its calling code: six in the
 * smallest countries, whose codes have three digits, eight elsewhere. Pure.
 *
 * @param string $code
 * @return int
 */
function pg_sms_number_shortest($code)
{
    return (strlen((string) $code) === 3) ? 6 : 8;
}

/**
 * One entry of pg_ad_conversion_calling_codes() taken apart. Pure.
 *
 * @param string $entry "code[/trunk|trunk]"
 * @return array the code, the trunk prefixes (longest first; none for "code/")
 */
function pg_sms_calling_entry($entry)
{
    $parts = explode('/', (string) $entry, 2);

    if (!isset($parts[1])) {
        return array($parts[0], array('0'));
    }

    return array($parts[0], ($parts[1] === '') ? array() : explode('|', $parts[1]));
}

/**
 * The ISO code of a country as stored with a contact, an order or an account
 * (a code, or a name on an imported row); of several, the first one known.
 *
 * @param string|array $country
 * @return string '' when none is known
 */
function pg_sms_country($country)
{
    static $known = array();

    foreach ((array) $country as $stored) {
        $stored = is_scalar($stored) ? trim((string) $stored) : '';

        if ($stored === '') {
            continue;
        }

        if (!isset($known[$stored])) {
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/ad_conversions.php');

            $code = strtoupper($stored);

            // A name: the shop's own countries, which need the database, know
            // more spellings than the shipped list.
            if (!isset(pg_ad_conversion_calling_codes()[$code])) {
                require_once(PG_FUNCTIONS_DIR . '/includes/sales_map.php');
                $code = (isset(db::$con) && db::$con) ? pg_ad_conversion_country_code($stored) : pg_sales_map_iso_code($stored);
            }

            $known[$stored] = isset(pg_ad_conversion_calling_codes()[$code]) ? $code : '';
        }

        if ($known[$stored] !== '') {
            return $known[$stored];
        }
    }

    return '';
}

/**
 * The countries a contact's number is read by, in the order they count: the
 * home address's, then the business address's. Pure.
 *
 * @param mixed $contact a row with home_country and business_country
 * @return string[] for pg_sms_number()
 */
function pg_sms_contact_countries($contact)
{
    return is_array($contact) ? array((string) ($contact['home_country'] ?? ''), (string) ($contact['business_country'] ?? '')) : array();
}

/**
 * The mobile number a contact holds, read by the contact's own country.
 *
 * @param int $contact_id
 * @return string E.164 digits, '' for none
 */
function pg_sms_contact_number($contact_id)
{
    $contact = ((int) $contact_id > 0) ? db_item("SELECT mobile_phone, home_country, business_country FROM contacts WHERE id = '" . (int) $contact_id . "'") : null;

    return is_array($contact) ? pg_sms_number((string) $contact['mobile_phone'], pg_sms_contact_countries($contact)) : '';
}

/**
 * The site's country, by which a number of a person without one is read
 * (pg_sms_site_country_pick()).
 *
 * @param string|null $hold a country to answer with from now on, '' to read
 *                          the site's again
 * @return string an ISO code, '' when it cannot be told
 */
function pg_sms_site_country($hold = null)
{
    static $held = '';
    static $site = null;

    if ($hold !== null) {
        $held = (string) $hold;
    }

    if ($held !== '') {
        return $held;
    }

    if (!defined('ORGANIZATION_COUNTRY') || !isset(db::$con) || !db::$con) {
        return '';
    }

    if ($site === null) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/organization_address.php');

        $site = pg_sms_site_country_pick(
            pg_sms_country(ORGANIZATION_COUNTRY),
            pg_organization_address_state(pg_organization_address()) === 'sample',
            defined('BASE_CURRENCY_CODE') ? (string) BASE_CURRENCY_CODE : '',
            pg_sms_country(pg_address_default_country()));
    }

    return $site;
}

/**
 * Which country the site is in: the organization's, unless its address is
 * still the sample a site once started with (whose country nobody chose);
 * then the one its currency belongs to, else the one its address forms start
 * with. Pure.
 *
 * @param string $organization ISO code of the organization's country, or ''
 * @param bool   $sample       the organization's address is a sample
 * @param string $currency     the base currency's code
 * @param string $default      ISO code of the default country of the forms
 * @return string an ISO code or ''
 */
function pg_sms_site_country_pick($organization, $sample, $currency, $default)
{
    if (((string) $organization !== '') && !$sample) {
        return (string) $organization;
    }

    $by_currency = pg_merchant_default_country('', $currency);

    return ($by_currency !== '') ? $by_currency : (string) $default;
}

/**
 * A number kept in the form pg_sms_number() gives (E.164 digits without the
 * plus), written so that pg_sms_number() reads it back unchanged. Without the
 * plus the digits would be read as a number typed the local way, and get the
 * calling code of the site's country in front of their own.
 *
 * @param string $number E.164 digits
 * @return string
 */
function pg_sms_dial($number)
{
    $number = (string) $number;

    return ($number === '') ? '' : '+' . $number;
}

/**
 * A time as Netgsm and İleti Merkezi write their dates: Turkish local time,
 * whatever zone the site is set to (as İYS, pg_iys_date()).
 *
 * @param int    $timestamp
 * @param string $format date() format
 * @return string
 */
function pg_sms_turkish_date($timestamp, $format)
{
    $date = new DateTime('@' . (int) $timestamp);
    $date->setTimezone(new DateTimeZone('Europe/Istanbul'));

    return $date->format((string) $format);
}

/**
 * The timestamp of a date Netgsm or İleti Merkezi wrote in Turkish local
 * time (14.11.2026 09:30:00, 2026-11-14 09:30:00); 0 when it cannot be read.
 *
 * @param string $text
 * @return int
 */
function pg_sms_turkish_time($text)
{
    $text = trim((string) $text);

    if ($text === '') {
        return 0;
    }

    try {
        $date = new DateTime($text, new DateTimeZone('Europe/Istanbul'));
    } catch (Exception $e) {
        return 0;
    }

    return max(0, $date->getTimestamp());
}

/**
 * A message as it is sent: line breaks as \n, a tab as a space, no other
 * control character, no spaces around it.
 *
 * @param mixed $text
 * @return string '' for text that is not valid UTF-8
 */
function pg_sms_text($text)
{
    $text = is_scalar($text) ? (string) $text : '';

    if (!mb_check_encoding($text, 'UTF-8')) {
        return '';
    }

    $text = str_replace(array("\r\n", "\r", "\t"), array("\n", "\n", ' '), $text);
    $text = preg_replace('/[\x00-\x08\x0B-\x1F\x7F]/', '', $text);

    return trim((string) $text);
}

/**
 * The longest message passed on, in characters. No message of the site's
 * comes near it; it stops a mistake (a whole e-mail body handed over as the
 * text) from going out as a dozen paid parts.
 *
 * @return int
 */
function pg_sms_max_length()
{
    return 1000;
}

/**
 * A failed send in the shape every send returns.
 *
 * @param string $error
 * @param bool   $retry
 * @return array ok, id, code, error, retry, uncertain
 */
function pg_sms_failure($error, $retry = false)
{
    return array('ok' => false, 'id' => '', 'code' => '', 'error' => (string) $error, 'retry' => (bool) $retry, 'uncertain' => false);
}

/**
 * What every message is checked for before any account is read: a known kind,
 * the sender identity for a marketing message, a number an SMS can be sent
 * to, a text that is not empty and, with a marketing message's identity and
 * type label appended (pg_sms_marketing_text()), not longer than
 * pg_sms_max_length(). The recipient's consent is asked separately
 * (pg_sms_marketing_permission()): it needs the database.
 *
 * @param mixed      $to
 * @param mixed      $text
 * @param mixed      $kind
 * @param array|null $marketing pg_sms_marketing_normalize() shape; read from
 *                              the settings when null
 * @param bool       $queued    the text is a queued body, which got its
 *                              footer when it was queued: it is not appended
 *                              again, so an identity or label changed since
 *                              does not give the message a second footer
 * @return array ok, number (E.164 digits), text (as it is sent), error
 */
function pg_sms_check($to, $text, $kind, $marketing = null, $queued = false)
{
    $kinds = pg_sms_kinds();
    $refused = array('ok' => false, 'number' => '', 'text' => '', 'error' => '');

    if (!is_string($kind) || !isset($kinds[$kind])) {
        $refused['error'] = lang('Unknown kind of SMS message.');
        return $refused;
    }

    if ($kinds[$kind]) {
        $marketing = is_array($marketing) ? pg_sms_marketing_normalize($marketing) : pg_sms_marketing_settings();

        if (!pg_sms_marketing_identity_filled($marketing)) {
            $refused['error'] = pg_sms_marketing_identity_missing();
            return $refused;
        }
    }

    $number = pg_sms_number($to);

    if ($number === '') {
        $refused['error'] = lang('This is not a mobile number an SMS can be sent to.');
        return $refused;
    }

    $text = pg_sms_text($text);

    if ($text === '') {
        $refused['error'] = lang('The message is empty.');
        return $refused;
    }

    if ($kinds[$kind] && !$queued) {
        $text = pg_sms_marketing_text($text, $marketing);
    }

    if (mb_strlen($text, 'UTF-8') > pg_sms_max_length()) {
        $refused['error'] = lang(array('string' => 'The message is longer than {var:1} characters.', 'vars' => array(pg_sms_max_length())));
        return $refused;
    }

    return array('ok' => true, 'number' => $number, 'text' => $text, 'error' => '');
}

/**
 * The marketing messages' sender identity and type label in a stored or
 * posted shape, every key present. Kept in connect_apps 'sms_templates'
 * under options.marketing, beside the order messages' templates.
 *
 * @param array|null $marketing
 * @return array trade_name, mersis (16 digits or ''), label ('' for the
 *               built-in one)
 */
function pg_sms_marketing_normalize($marketing)
{
    $marketing = is_array($marketing) ? $marketing : array();
    $normal = array();

    foreach (array('trade_name', 'mersis', 'label') as $key) {
        $normal[$key] = (isset($marketing[$key]) && is_scalar($marketing[$key])) ? pg_sms_text(str_replace("\n", ' ', (string) $marketing[$key])) : '';
    }

    return $normal;
}

/**
 * The site's sender identity and type label.
 *
 * @return array pg_sms_marketing_normalize()
 */
function pg_sms_marketing_settings()
{
    $app = (function_exists('pg_connect_schema_ready') && pg_connect_schema_ready()) ? pg_connect_app('sms_templates') : null;

    return pg_sms_marketing_normalize((is_array($app) && isset($app['options']['marketing'])) ? $app['options']['marketing'] : null);
}

/**
 * The type label a marketing message carries while the setting is empty, in
 * the site's language when the message is checked.
 *
 * @return string
 */
function pg_sms_marketing_label_default()
{
    return lang('This is a promotion, campaign and information message.');
}

/**
 * Whether a marketing message can name its sender: a trade name or a MERSİS
 * number is set.
 *
 * @param array $marketing pg_sms_marketing_normalize()
 * @return bool
 */
function pg_sms_marketing_identity_filled($marketing)
{
    return ($marketing['trade_name'] !== '') || ($marketing['mersis'] !== '');
}

/**
 * The reason a marketing message is refused while the identity is empty; the
 * settings ask the MERSİS number in Turkey alone.
 *
 * @return string
 */
function pg_sms_marketing_identity_missing()
{
    if (strtoupper(trim(pg_address_default_country())) !== 'TR') {
        return lang('A marketing SMS needs the sender identity: fill in the trade name in Site Settings › Communication › SMS messages.');
    }

    return lang('A marketing SMS needs the sender identity: fill in the trade name or the MERSİS number in Site Settings › Communication › SMS messages.');
}

/**
 * What a marketing message carries below its text: a line with the trade
 * name and the MERSİS number, then the type label.
 *
 * @param array $marketing pg_sms_marketing_normalize()
 * @return string
 */
function pg_sms_marketing_footer($marketing)
{
    $identity = $marketing['trade_name'];

    if ($marketing['mersis'] !== '') {
        $identity = trim($identity . ' ' . lang(array('string' => 'MERSİS No: {var:1}', 'vars' => array($marketing['mersis']))));
    }

    return $identity . "\n" . (($marketing['label'] !== '') ? $marketing['label'] : pg_sms_marketing_label_default());
}

/**
 * A marketing message as it is sent: its text, then a line with the trade
 * name and the MERSİS number, then the type label. A text that already ends
 * with them (a queued message checked again when it is sent) is returned as
 * it is, so they are never appended twice.
 *
 * @param string $text      pg_sms_text()
 * @param array  $marketing pg_sms_marketing_normalize()
 * @return string
 */
function pg_sms_marketing_text($text, $marketing)
{
    $footer = pg_sms_marketing_footer($marketing);
    $text = (string) $text;

    if (($text === $footer) || (substr($text, -strlen("\n" . $footer)) === "\n" . $footer)) {
        return $text;
    }

    return ($text === '') ? $footer : $text . "\n" . $footer;
}

/**
 * The latest SMS marketing answer of each contact. Pure.
 *
 * @param array[] $rows consent_log rows of channel sms, purpose marketing:
 *                      id, created_at, contact_id, channel, purpose, status
 * @return array contact_id => status
 */
function pg_sms_marketing_answers($rows)
{
    $per_contact = array();

    foreach ((array) $rows as $row) {
        if (is_array($row) && isset($row['contact_id'])) {
            $per_contact[(int) $row['contact_id']][] = $row;
        }
    }

    $answers = array();

    foreach ($per_contact as $contact_id => $contact_rows) {
        $current = pg_consent_log_current($contact_rows);

        if (isset($current['sms:marketing']['status'])) {
            $answers[$contact_id] = (string) $current['sms:marketing']['status'];
        }
    }

    ksort($answers);

    return $answers;
}

/**
 * Why a marketing message may not go to a number, '' when it may: a yes
 * given here by one of the contacts with the number, no contact's last answer
 * a no, and no refusal İYS holds for one of them. İYS's own approval is no
 * consent here and its silence stops nothing: İYS never narrows sending
 * further than the answers given on the site. Pure.
 *
 * @param array $answers contact_id => latest status (pg_sms_marketing_answers())
 * @param array $iys     contact_id => contacts.iys_sms_status
 * @return string
 */
function pg_sms_marketing_refusal($answers, $iys)
{
    if (in_array('refused', (array) $answers, true)) {
        return lang('The recipient refused marketing messages by SMS.');
    }

    if (in_array('refused', (array) $iys, true)) {
        return lang('İYS records that the recipient refused marketing messages by SMS.');
    }

    if (!in_array('granted', (array) $answers, true)) {
        return lang('The recipient has not consented to marketing messages by SMS.');
    }

    return '';
}

/**
 * Every form a stored phone number that reads as this number can take, once
 * pg_sms_number_separators() are dropped: the plus and 00 forms, the bare
 * digits, and the national ones, with and without the prefix dialled inside
 * the country (after the country code too, where it may have stood in
 * brackets). A form too short to be a whole number is left out. The national
 * forms of one number are those of others elsewhere, so a row found by them
 * is read with its own country before it counts as this number
 * (pg_sms_number()).
 *
 * @param string $digits pg_sms_number()
 * @return string[]
 */
function pg_sms_number_variants($digits)
{
    $digits = (string) $digits;

    if (preg_match('/^905\d{9}$/', $digits)) {
        $national = substr($digits, 2);

        return array($national, '0' . $national, $digits, '+' . $digits, '00' . $digits, '900' . $national, '+900' . $national, '00900' . $national);
    }

    if (!preg_match('/^[1-9]\d{7,14}$/', $digits)) {
        return array();
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/ad_conversions.php');

    $variants = array('+' . $digits, '00' . $digits, $digits);

    foreach (array_unique(pg_ad_conversion_calling_codes()) as $entry) {
        list($code, $trunks) = pg_sms_calling_entry($entry);

        if (strpos($digits, $code) !== 0) {
            continue;
        }

        $national = substr($digits, strlen($code));

        if ($trunks) {
            array_push($variants, $code . '0' . $national, '+' . $code . '0' . $national, '00' . $code . '0' . $national);
        }

        if (strlen($national) < pg_sms_number_shortest($code)) {
            continue;
        }

        $variants[] = $national;

        foreach ($trunks as $trunk) {
            $variants[] = $trunk . $national;
        }
    }

    return array_values(array_unique($variants));
}

/**
 * Whether a stored phone number is this number under any country's rule,
 * whichever country the person has: the wide reading a refusal is found by,
 * so that a no given while the number was read another way still counts. A
 * yes never does. Pure.
 *
 * @param mixed  $phone  as stored
 * @param string $number E.164 digits
 * @return bool
 */
function pg_sms_number_near($phone, $number)
{
    $plain = is_scalar($phone) ? str_replace(pg_sms_number_separators(), '', trim((string) $phone)) : '';

    return ($plain !== '') && in_array($plain, pg_sms_number_variants($number), true);
}

/**
 * Every character pg_sms_number() drops from a number: the brackets, dots,
 * slashes and dashes (the typographic ones and the minus sign too), each
 * character PCRE's Unicode \s reads as white space, and the invisible marks
 * a number copied from a contact card or a web page carries (soft hyphen,
 * zero-width characters, direction marks, byte order mark), as UTF-8.
 *
 * @return string[]
 */
function pg_sms_number_separators()
{
    static $separators = array();

    if ($separators) {
        return $separators;
    }

    $code_points = array(
        0x09, 0x0A, 0x0B, 0x0C, 0x0D, 0x20, 0x85, 0xA0, 0x1680, 0x180E,
        0x2000, 0x2001, 0x2002, 0x2003, 0x2004, 0x2005, 0x2006, 0x2007,
        0x2008, 0x2009, 0x200A, 0x2028, 0x2029, 0x202F, 0x205F, 0x3000,
        0x2010, 0x2011, 0x2012, 0x2013, 0x2014, 0x2015, 0x2212,
        0xAD, 0x061C, 0x200B, 0x200C, 0x200D, 0x200E, 0x200F,
        0x202A, 0x202B, 0x202C, 0x202D, 0x202E, 0x2060,
        0x2066, 0x2067, 0x2068, 0x2069, 0xFEFF,
    );

    $separators = array('-', '(', ')', '.', '/');

    foreach ($code_points as $code_point) {
        $separators[] = pg_sms_utf8_char($code_point);
    }

    return $separators;
}

/**
 * One code point (below U+10000) as UTF-8, without mbstring.
 *
 * @param int $code_point
 * @return string
 */
function pg_sms_utf8_char($code_point)
{
    if ($code_point < 0x80) {
        return chr($code_point);
    }

    if ($code_point < 0x800) {
        return chr(0xC0 | ($code_point >> 6)) . chr(0x80 | ($code_point & 0x3F));
    }

    return chr(0xE0 | ($code_point >> 12)) . chr(0x80 | (($code_point >> 6) & 0x3F)) . chr(0x80 | ($code_point & 0x3F));
}

/**
 * A phone column in SQL without pg_sms_number_separators(), to compare with
 * pg_sms_number_variants(): a number stored with a no-break space, a tab or
 * a line break is found like one stored with plain spaces. None of the
 * separators is a quote or a backslash, so each sits in its literal as is.
 *
 * @param string $column a trusted column name
 * @return string
 */
function pg_sms_number_sql($column)
{
    $stripped = $column;

    foreach (pg_sms_number_separators() as $separator) {
        $stripped = "REPLACE(" . $stripped . ", '" . $separator . "', '')";
    }

    return $stripped;
}

/**
 * The digits a phone number typed into a search is looked for by: without
 * separators, the Turkish country code or the leading 0, so 0532…, +90 532…
 * and 0090 532… find one another whichever of them is stored. '' when the
 * text is not a phone number, or is a part too short to tell (fewer than
 * seven digits).
 *
 * @param mixed $text
 * @return string
 */
function pg_phone_search_digits($text)
{
    if (!is_scalar($text)) {
        return '';
    }

    $digits = str_replace(pg_sms_number_separators(), '', trim((string) $text));

    if (!preg_match('/^\+?\d{7,17}$/D', $digits)) {
        return '';
    }

    if (preg_match('/^(?:\+?90|0090|0)([1-9]\d{9})$/D', $digits, $match)) {
        return $match[1];
    }

    return (string) preg_replace('/^(?:\+|00(?=[1-9]))/', '', $digits);
}

/**
 * The part of a typed phone number a search looks for: its digits without the
 * calling code of any country and without the leading 0, so (555) 123-4567
 * and +1 555 123 4567, or 0171 1234567 and +49 171 1234567, find one another
 * whichever of them is stored. The code is known by the + or 00 before it;
 * without one only Turkey's 90 and North America's 1 are, by the length of
 * the number. '' as pg_phone_search_digits() answers it.
 *
 * @param mixed $text
 * @return string
 */
function pg_phone_search_national($text)
{
    $digits = pg_phone_search_digits($text);

    if ($digits === '') {
        return '';
    }

    $national = $digits;
    $typed = str_replace(pg_sms_number_separators(), '', trim((string) $text));

    if (preg_match('/^(?:\+|00)([1-9]\d+)$/D', $typed, $match)) {
        static $codes = array();

        if (!$codes) {
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/ad_conversions.php');

            foreach (pg_ad_conversion_calling_codes() as $entry) {
                $codes[explode('/', $entry, 2)[0]] = true;
            }
        }

        // No calling code begins with another, so the first that fits is it.
        for ($length = 1; $length <= 3; $length++) {
            if (isset($codes[substr($match[1], 0, $length)])) {
                $national = substr($match[1], $length);
                break;
            }
        }
    } elseif (preg_match('/^1([2-9]\d{9})$/D', $digits, $match)) {
        $national = $match[1];
    }

    // The 0 dialled inside the country. "000 00 01" is the end of a number.
    $national = (string) preg_replace('/^0(?=[1-9]\d{6})/', '', $national);

    return (strlen($national) >= 7) ? $national : $digits;
}

/**
 * A phone column for pg_list_search_where(), compared by digits
 * (pg_phone_search_national()); a word that is no phone number skips it.
 *
 * @param string $column a trusted column name
 * @return array
 */
function pg_phone_search_column($column)
{
    return array('expr' => pg_sms_number_sql($column), 'term' => 'pg_phone_search_national');
}

/**
 * The condition of a phone filter box: the text as typed, or the same number
 * written another way.
 *
 * @param string $column a trusted column name
 * @param string $value  the box
 * @return array pg_list_search_where()
 */
function pg_phone_search_where($column, $value)
{
    return pg_list_search_where(array($value), array($column, pg_phone_search_column($column)));
}

/**
 * The conditions a picker's LIKE search adds to find a person by phone
 * number, however either is written (pg_phone_search_national()): " OR ..."
 * for each column, or '' when the text is no phone number.
 *
 * Taking the separators out of a number is dear, one REPLACE() for each kind
 * of space and dash, so the digits in their order with anything between them
 * are asked first: 0.1 s for 0.77 s on 200,000 rows. No number is lost, as
 * one that holds the digits side by side holds them in their order.
 *
 * @param string[] $columns trusted column names
 * @param mixed    $text    the search box
 * @return string
 */
function pg_phone_search_or_sql(array $columns, $text)
{
    $digits = pg_phone_search_national($text);
    $sql = '';

    if ($digits !== '') {
        foreach ($columns as $column) {
            $sql .= " OR (" . $column . " LIKE '%" . implode('%', str_split($digits)) . "%' AND "
                . pg_sms_number_sql($column) . " LIKE '%" . $digits . "%')";
        }
    }

    return $sql;
}

/**
 * The phone number a picker shows of a person: the one the search found, else
 * the first filled, in the order of the keys. Pure.
 *
 * @param array    $row  the person's row
 * @param string[] $keys its phone columns
 * @param mixed    $text the search box
 * @return string '' when none is filled
 */
function pg_phone_search_shown($row, array $keys, $text = '')
{
    $digits = pg_phone_search_national($text);
    $first = '';

    foreach ($keys as $key) {
        $phone = trim((string) ($row[$key] ?? ''));

        if ($phone === '') {
            continue;
        }

        if (($digits !== '') && (strpos(str_replace(pg_sms_number_separators(), '', $phone), $digits) !== false)) {
            return $phone;
        }

        $first = ($first === '') ? $phone : $first;
    }

    return $first;
}

/**
 * The SQL condition that keeps, of a contact's orders, the latest placed one:
 * the order whose billing phone a checkout SMS answer was about. An open
 * basket (status 'incomplete') carries the contact of a logged-in visitor
 * from its creation, mostly with no billing phone, so it is passed over. So
 * is a counter sale, whose phone no checkout asked about, and an order that
 * follows another, which has the phone of the older one.
 * pg_sms_marketing_permission(), pg_iys_push_rows() and
 * pg_iys_apply_sms_changes() read the same order through it.
 *
 * @param string $alias the alias of the orders table in the outer query
 * @return string
 */
function pg_sms_checkout_order_sql($alias)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_follow_counts.php');

    return "(" . $alias . ".status <> 'incomplete')" . pg_counter_sale_left_out_sql($alias) . pg_order_own_sale_sql($alias) . "
            AND (" . $alias . ".id = (SELECT MAX(latest.id) FROM orders AS latest WHERE (latest.contact_id = " . $alias . ".contact_id) AND (latest.status <> 'incomplete')" . pg_counter_sale_left_out_sql('latest') . pg_order_own_sale_sql('latest') . "))";
}

/**
 * The text of the SMS marketing consent box a visitor ticks. Consent given
 * there covers WhatsApp's marketing templates too, so while WhatsApp is set
 * up the box names both.
 *
 * @return string
 */
function pg_sms_opt_in_label()
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/whatsapp.php');

    return pg_whatsapp_ready()
        ? lang('I want to receive campaign and offer messages by SMS and WhatsApp.')
        : lang('I want to receive campaign and offer messages by SMS.');
}

/**
 * The contacts a marketing message to a number is about, from the rows the
 * lookup found: each contact whose phone pg_sms_number() reads as the number
 * by the row's country, once, with its İYS status. İYS is Turkey's register,
 * so a status it holds counts for a Turkish mobile number only: a contact
 * whose number is now one of another country is judged by the answers given
 * on the site. Pure but for the site's country.
 *
 * @param array[] $rows   id, phone, iys, country (as pg_sms_number() takes it)
 * @param string  $number E.164 digits
 * @param bool    $near   the other contacts in place of these: those whose
 *                        phone is the number only by another country's rule
 *                        (pg_sms_number_near())
 * @return array contact_id => contacts.iys_sms_status, by contact id
 */
function pg_sms_marketing_contacts_pick($rows, $number, $near = false)
{
    $exact = array();
    $others = array();
    $iys_number = (strpos((string) $number, '905') === 0);

    foreach ((array) $rows as $row) {
        if (!is_array($row) || !isset($row['id'], $row['phone'])) {
            continue;
        }

        $iys = ($iys_number && isset($row['iys'])) ? (string) $row['iys'] : '';

        if (pg_sms_number((string) $row['phone'], $row['country'] ?? '') === (string) $number) {
            $exact[(int) $row['id']] = $iys;
        } elseif (pg_sms_number_near($row['phone'], $number)) {
            $others[(int) $row['id']] = $iys;
        }
    }

    $contacts = $near ? array_diff_key($others, $exact) : $exact;
    ksort($contacts);

    return $contacts;
}

/**
 * The rows pg_sms_marketing_contacts_pick() chooses from, for several numbers
 * with one read of each table: neither read can use an index, so a campaign's
 * audience asked number by number would read both tables once for each. They
 * are the contacts whose mobile number can be one of the numbers, and those
 * whose answer at a checkout was about it (the billing phone of their latest
 * order, as pg_iys_push_number() pushes it).
 *
 * @param array $numbers E.164 digits (pg_sms_check())
 * @return array[] id, phone, iys, country
 */
function pg_sms_marketing_contacts_found($numbers)
{
    $variants = array();

    foreach ((array) $numbers as $number) {
        foreach (pg_sms_number_variants($number) as $variant) {
            $variants[$variant] = true;
        }
    }

    if (!$variants) {
        return array();
    }

    $in = "('" . implode("', '", array_map('e', array_map('strval', array_keys($variants)))) . "')";
    $iys_column = pg_schema_has('contacts', 'iys_sms_status') ? 'contacts.iys_sms_status' : "''";
    $found = array();

    foreach ((array) db_items(
        "SELECT contacts.id, contacts.mobile_phone AS phone, contacts.home_country, contacts.business_country, " . $iys_column . " AS iys
        FROM contacts
        WHERE
            (contacts.mobile_phone <> '')
            AND (" . pg_sms_number_sql('contacts.mobile_phone') . " IN " . $in . ")") as $row) {
        $found[] = array('country' => pg_sms_contact_countries($row)) + $row;
    }

    $ordered = (array) db_items(
        "SELECT contacts.id, orders.contact_id, orders.order_date, orders.billing_phone_number AS phone, orders.billing_country AS country, " . $iys_column . " AS iys
        FROM orders
        JOIN contacts ON contacts.id = orders.contact_id
        WHERE
            (orders.contact_id > 0)
            AND (" . pg_sms_number_sql('orders.billing_phone_number') . " IN " . $in . ")
            AND " . pg_sms_checkout_order_sql('orders') . "
            AND EXISTS (
                SELECT 1 FROM consent_log
                WHERE
                    (consent_log.contact_id = orders.contact_id)
                    AND (consent_log.channel = 'sms')
                    AND (consent_log.source = 'checkout'))");

    foreach (pg_contact_since_rows('orders', $ordered) as $row) {
        if ((int) $row['contact_id'] > 0) {
            unset($row['contact_id'], $row['order_date']);
            $found[] = $row;
        }
    }

    return $found;
}

/**
 * The contacts a refusal that came from a number is written for: those a
 * marketing message to the number is about, the checkout ones included. When
 * no contact's number reads as it, those whose stored number can be it by
 * another country's rule: the message they answer may have been sent while
 * their number was read that way. Those are few on any list: the contacts
 * whose whole stored text is one of the ten or so forms of this very number
 * (pg_sms_number_variants()), in practice one or two. A short or broken
 * number is no form of it, however many of them a list has.
 *
 * @param string $number E.164 digits
 * @return array contact_id => contacts.iys_sms_status
 */
function pg_sms_marketing_contacts($number)
{
    $found = pg_sms_marketing_contacts_found(array($number));
    $contacts = pg_sms_marketing_contacts_pick($found, $number);

    return $contacts ? $contacts : pg_sms_marketing_contacts_pick($found, $number, true);
}

/**
 * Why a marketing message may not go to each of several numbers, from the
 * contacts the lookup found and their answers: a yes counts from a contact
 * whose number it is, a no from any contact whose stored number can be it. The
 * no of such another contact keeps the text back and says so in its own words:
 * it is not told, nor written, as the refusal of the contact whose number it
 * is. Pure but for the site's country.
 *
 * @param array[] $found   pg_sms_marketing_contacts_found()
 * @param array   $answers pg_sms_marketing_answers() of those contacts
 * @param array   $numbers E.164 digits
 * @return array number => reason, '' when it may go
 */
function pg_sms_marketing_permissions_of($found, $answers, $numbers)
{
    $by_phone = array();

    // A row is a contact of every number its stored text can be, so it is
    // looked up by the text, not by what it reads as.
    foreach ((array) $found as $row) {
        $by_phone[str_replace(pg_sms_number_separators(), '', trim((string) $row['phone']))][] = $row;
    }

    $refusals = array();

    foreach ((array) $numbers as $number) {
        $rows = array();

        foreach (pg_sms_number_variants($number) as $variant) {
            if (isset($by_phone[$variant])) {
                $rows = array_merge($rows, $by_phone[$variant]);
            }
        }

        $contacts = pg_sms_marketing_contacts_pick($rows, $number);
        $near = pg_sms_marketing_contacts_pick($rows, $number, true);
        $refusal = pg_sms_marketing_refusal(array_intersect_key($answers, $contacts), $contacts);

        if (($refusal === '') && (in_array('refused', array_intersect_key($answers, $near), true) || in_array('refused', $near, true))) {
            $refusal = lang('Another contact whose number may be the same refused marketing messages by SMS.');
        }

        $refusals[(string) $number] = $refusal;
    }

    return $refusals;
}

/**
 * Why a marketing message may not go to a number, read from the database.
 *
 * @param string $number E.164 digits (pg_sms_check())
 * @return string '' when it may go
 */
function pg_sms_marketing_permission($number)
{
    $refusals = pg_sms_marketing_permissions(array($number));

    return $refusals[(string) $number];
}

/**
 * pg_sms_marketing_permission() of several numbers, read in groups.
 *
 * @param array $numbers E.164 digits
 * @return array number => why a marketing message may not go to it, '' when
 *               it may
 */
function pg_sms_marketing_permissions($numbers)
{
    $refusals = array();
    $ready = function_exists('pg_consent_log_ready') && pg_consent_log_ready();

    foreach (array_chunk((array) $numbers, 1000) as $chunk) {
        $found = $ready ? pg_sms_marketing_contacts_found($chunk) : array();
        $answers = array();

        if ($found) {
            $rows = db_items(
                "SELECT id, created_at, contact_id, channel, purpose, status
                FROM consent_log
                WHERE
                    (channel = 'sms')
                    AND (purpose = 'marketing')
                    AND (contact_id IN ('" . implode("', '", array_unique(array_map('intval', array_column($found, 'id')))) . "'))"
                // A yes given under the number before counts for nobody; a no stays.
                . pg_contact_since_sql('consent_log', array_column($found, 'id'), '', "consent_log.status = 'refused'"));

            $answers = pg_sms_marketing_answers(is_array($rows) ? $rows : array());
        }

        // Numbers as keys are integers: added, not merged, they keep them.
        $refusals += pg_sms_marketing_permissions_of($found, $answers, $chunk);
    }

    return $refusals;
}

/**
 * The marketing settings of a post of the SMS Messages card; no database.
 *
 * @param array $post
 * @param array $before pg_sms_marketing_settings()
 * @return array|null marketing (pg_sms_marketing_normalize()), changed, marks
 *                    (field => sentence); null when the post has no such card
 */
function pg_sms_marketing_settings_decide($post, $before)
{
    if (empty($post['sms_msg_card'])) {
        return null;
    }

    $marketing = pg_sms_marketing_normalize(array(
        'trade_name' => pg_sms_post($post, 'sms_mkt_trade_name'),
        'mersis'     => preg_replace('/[\s.-]+/', '', pg_sms_post($post, 'sms_mkt_mersis')),
        'label'      => pg_sms_post($post, 'sms_mkt_label'),
    ));

    $before = pg_sms_marketing_normalize($before);
    $built_in = function ($code) {
        return pg_sms_text(pg_lang_wording(pg_tr_hold_language('en', 'pg_sms_marketing_label_default'), $code));
    };
    $marketing['label'] = pg_built_in_text_posted($marketing['label'], $before['label'], isset($post['sms_msg_language']) ? $post['sms_msg_language'] : '', $built_in, lang(array('info' => true)));

    $marks = array();

    if (($marketing['mersis'] !== '') && !preg_match('/^\d{16}$/', $marketing['mersis'])) {
        $marks['sms_mkt_mersis'] = lang('A MERSİS number has 16 digits.');
    }

    foreach (array('trade_name' => 120, 'label' => 120) as $key => $max) {
        if (mb_strlen($marketing[$key], 'UTF-8') > $max) {
            $marks['sms_mkt_' . $key] = lang(array('string' => 'At most {var:1} characters.', 'vars' => array($max)));
        }
    }

    // Strict: a loose comparison reads two numeric-looking values ("0100" and
    // "100") as the same number.
    return array(
        'marketing' => $marketing,
        'changed'   => ($marketing !== $before),
        'marks'     => $marks,
    );
}

/**
 * Loads a provider's driver.
 *
 * @param string $provider
 * @return bool whether its functions are there
 */
function pg_sms_driver($provider)
{
    $definition = pg_sms_provider_definition($provider);

    if ($definition === null) {
        return false;
    }

    $file = PG_FUNCTIONS_DIR . '/includes/sms/' . $definition['file'];

    if (!function_exists('pg_sms_' . $provider . '_send') && is_file($file)) {
        require_once($file);
    }

    return function_exists('pg_sms_' . $provider . '_send') && function_exists('pg_sms_' . $provider . '_senders');
}

/**
 * Whether a provider can text a number. A driver names the numbers it takes
 * with pg_sms_<key>_number() ('' for one it does not take): Netgsm takes
 * Turkish mobile numbers only, its international sending being a separate
 * permission on the account. A number kept for a message sent later (a
 * back-in-stock request) is asked about first: queued as it is, it would be
 * refused only when the general job sends it. A driver without that function
 * takes every number pg_sms_number() reads.
 *
 * @param string $number   E.164 digits, as pg_sms_number() gives them
 * @param string $provider a pg_sms_providers() key: pg_sms_provider() for the
 *                         one messages go through, '' when SMS is not set up
 * @return bool false without a provider
 */
function pg_sms_reachable($number, $provider)
{
    $number = (string) $number;

    // Only the stored form: digits that pg_sms_dial() reads back unchanged.
    if (($number === '') || (pg_sms_number(pg_sms_dial($number)) !== $number) || !pg_sms_driver((string) $provider)) {
        return false;
    }

    $rule = 'pg_sms_' . $provider . '_number';

    return !function_exists($rule) || ($rule($number) !== '');
}

/**
 * Sends one message.
 *
 * @param string $to   a mobile number in any form pg_sms_number() reads
 * @param string $text
 * @param string $kind one of pg_sms_kinds()
 * @param bool   $queued the text is a queued body (pg_sms_queue_run()),
 *                       already carrying a marketing message's footer
 * @param string $provider the provider to send through when it is
 *                       connected (a test from its page of Connections);
 *                       '' for the one SMS sends with
 * @return array ok, id (the provider's id for the message), code (the
 *               provider's result code), error (a sentence for the operator),
 *               retry (whether sending it again cannot deliver it twice, so
 *               trying later may succeed), uncertain (the provider may have
 *               taken it although no success came back: sending it again
 *               could deliver it twice)
 */
function pg_sms_send($to, $text, $kind, $queued = false, $provider = '')
{
    $check = pg_sms_check($to, $text, $kind, null, $queued);

    if (!$check['ok']) {
        return pg_sms_failure($check['error']);
    }

    $number = $check['number'];
    $text = $check['text'];
    $kinds = pg_sms_kinds();

    // Asked again when a queued message is sent: a refusal given since it
    // was queued stops it.
    if ($kinds[$kind]) {
        $refusal = pg_sms_marketing_permission($number);

        if ($refusal !== '') {
            return pg_sms_failure($refusal);
        }
    }

    // Anyone can sign in to a demonstration site, so it sends nothing, as it
    // sends no e-mail (email() in includes/fn/mail.php).
    if (function_exists('pg_demo') && pg_demo()) {
        return pg_sms_failure(lang('No text message is sent from a demonstration site.'));
    }

    if ($provider === '') {
        $provider = pg_sms_provider();
    } elseif (!pg_sms_app_complete(pg_sms_app($provider))) {
        $provider = '';
    }

    if ($provider === '') {
        return pg_sms_failure(lang('SMS is not set up.'));
    }

    if (!pg_sms_driver($provider)) {
        return pg_sms_failure(lang('The SMS provider could not be loaded.'));
    }

    $send = 'pg_sms_' . $provider . '_send';

    return $send(pg_sms_app($provider), $number, $text, $kinds[$kind]);
}

/**
 * The sender names approved on an account: the check of a user code and
 * password that costs no credit.
 *
 * @param string $provider
 * @param array  $app pg_sms_app() shape
 * @return array ok, senders, code, error, refused (the provider answered and
 *               refused the account; false when it could not be asked)
 */
function pg_sms_senders($provider, $app)
{
    if (!pg_sms_driver($provider)) {
        return array('ok' => false, 'senders' => array(), 'code' => '', 'error' => lang('The SMS provider could not be loaded.'), 'refused' => false);
    }

    $senders = 'pg_sms_' . $provider . '_senders';

    return $senders($app);
}

/**
 * The approved spelling of a sender name, compared without regard to case.
 * Where the provider says so (user_sends: Netgsm, whose user code is the
 * account's number), the user code is a sender too, listed or not; the
 * caller passes it only then (pg_sms_sender_approved()).
 *
 * @param string $sender
 * @param array  $senders the provider's list
 * @param string $user    the account's user code, '' when it sends nothing
 * @return string '' when it is not among them
 */
function pg_sms_sender_match($sender, $senders, $user = '')
{
    if (((string) $sender !== '') && ((string) $sender === (string) $user)) {
        return (string) $sender;
    }

    $wanted = mb_strtolower(trim((string) $sender), 'UTF-8');

    foreach ($senders as $approved) {
        if ($approved === $sender) {
            return $approved;
        }
    }

    foreach ($senders as $approved) {
        if (mb_strtolower($approved, 'UTF-8') === $wanted) {
            return $approved;
        }
    }

    return '';
}

/**
 * The approved spelling of a sender name on a provider's account.
 *
 * @param string $provider
 * @param string $sender
 * @param array  $senders the provider's list
 * @param string $user    the account's user code or API key
 * @return string '' when it is not approved
 */
function pg_sms_sender_approved($provider, $sender, $senders, $user)
{
    $definition = pg_sms_provider_definition($provider);

    return pg_sms_sender_match($sender, $senders, (($definition !== null) && $definition['user_sends']) ? $user : '');
}

/**
 * How long a driver's HTTP call may take, in seconds: in all, and until the
 * connection is made.
 *
 * @param array|null $set timeout, connect_timeout for the calls that follow;
 *                        null only reads
 * @return array timeout, connect_timeout
 */
function pg_sms_http_limits($set = null)
{
    static $limits = array('timeout' => 20, 'connect_timeout' => 10);

    if (is_array($set)) {
        $limits = array('timeout' => (int) $set['timeout'], 'connect_timeout' => (int) $set['connect_timeout']);
    }

    return $limits;
}

/**
 * A driver's HTTP call. The provider's address is fixed in its driver, never
 * typed by anyone, so this is a fixed-host call (pg_curl_run()) with the
 * certificate checks the carriers and the update channel use; a redirect is
 * not followed. The cURL error number, a proxy's answer to the tunnel and the
 * bytes of the request that went out tell a caller whether the request can
 * have reached the provider (pg_sms_http_never_sent()).
 *
 * @param string $method
 * @param array  $request url, headers, body (optional)
 * @return array status (0 when nothing came back), body, error (a transport
 *               problem, '' when the provider answered), errno (cURL's error
 *               number, 0 when the provider answered), connect (the HTTP
 *               status a proxy answered the tunnel request with, 0 without a
 *               proxy), request_size (bytes of request headers written; 0
 *               when no request went out)
 */
function pg_sms_http($method, $request)
{
    // Nothing left the server: reported as cURL's CURLE_FAILED_INIT, which
    // pg_sms_http_never_sent() counts as a request that reached nobody.
    if (!function_exists('curl_init')) {
        return array('status' => 0, 'body' => '', 'error' => lang('cURL is not available on this server.'), 'errno' => 2, 'connect' => 0, 'request_size' => 0);
    }

    $limits = pg_sms_http_limits();
    $options = array(
        'headers'         => (array) $request['headers'],
        'timeout'         => $limits['timeout'],
        'connect_timeout' => $limits['connect_timeout'],
        'user_agent'      => 'Pinegrap/' . (defined('VERSION') ? VERSION : '') . ' (+sms)',
    );

    if (isset($request['body']) && ((string) $request['body'] !== '')) {
        $options['body'] = (string) $request['body'];
    }

    $answer = pg_curl_run((string) $method, (string) $request['url'], $options);

    if ($answer['errno'] !== 0) {
        return array(
            'status'  => 0,
            'body'    => '',
            'error'   => trim($answer['error'] . pg_curl_tls_hint($answer['errno'])),
            'errno'   => $answer['errno'],
            'connect' => $answer['connect'],
            'request_size' => $answer['request_size'],
        );
    }

    return array('status' => $answer['status'], 'body' => $answer['body'], 'error' => '', 'errno' => 0, 'connect' => $answer['connect'], 'request_size' => $answer['request_size']);
}

/**
 * Whether a transport error came before anything reached the provider: cURL
 * could not start, the proxy or the provider's name could not be resolved,
 * no connection was made, the TLS handshake failed, a proxy refused the
 * tunnel to the provider, or not a byte of the request went out. After any
 * other one (a timeout once the request was written above all) the provider
 * may have taken the request, so sending it again could deliver a message
 * twice.
 *
 * @param int $errno        cURL's error number
 * @param int $connect      the status a proxy answered the tunnel request
 *                          with (pg_sms_http()), 0 without a proxy
 * @param int $request_size bytes of request headers written (pg_sms_http()),
 *                          -1 when not known
 * @return bool
 */
function pg_sms_http_never_sent($errno, $connect = 0, $request_size = -1)
{
    $errno = (int) $errno;

    // CURLE_FAILED_INIT, CURLE_COULDNT_RESOLVE_PROXY,
    // CURLE_COULDNT_RESOLVE_HOST, CURLE_COULDNT_CONNECT.
    if (in_array($errno, array(2, 5, 6, 7), true)) {
        return true;
    }

    // The TLS handshake and the certificate checks end before the request is
    // written: CURLE_SSL_CONNECT_ERROR, CURLE_SSL_CERTPROBLEM,
    // CURLE_SSL_CIPHER, CURLE_PEER_FAILED_VERIFICATION,
    // CURLE_SSL_ENGINE_INITFAILED, CURLE_SSL_CACERT_BADFILE,
    // CURLE_SSL_ISSUER_ERROR, CURLE_SSL_PINNEDPUBKEYNOTMATCH,
    // CURLE_SSL_INVALIDCERTSTATUS. A server without an up-to-date CA bundle
    // fails here on every message until the bundle is fixed.
    if (in_array($errno, array(35, 58, 59, 60, 66, 77, 83, 90, 91), true)) {
        return true;
    }

    // No request was written: a connection that timed out before it was
    // made among others. cURL 8 does not count a proxy's tunnel request
    // here; older versions do, which only makes this answer more cautious.
    if (($errno !== 0) && ((int) $request_size === 0)) {
        return true;
    }

    // A proxy that answered the tunnel request with a refusal opened no way
    // to the provider, whatever number cURL reports it under (cURL 8.5 says
    // 56, a receive error that on its own could come after the request).
    return ($errno !== 0) && ((int) $connect >= 300);
}


/* ---------------------------------------------------------------------------
   The queue (sms_outbox)
   --------------------------------------------------------------------------- */

/**
 * Whether the 2026.11.0 upgrade has created sms_outbox.
 *
 * @return bool
 */
function pg_sms_queue_ready()
{
    return pg_schema_has('sms_outbox');
}

/**
 * Whether queued messages are being sent: the general job, the only job that
 * works this queue, finished within the last fifteen minutes. Asked once per
 * request.
 *
 * @return bool
 */
function pg_sms_job_alive()
{
    static $alive = null;

    if ($alive === null) {
        $alive = pg_schema_has('cron_runs')
            && pg_mail_should_queue((int) db_value("SELECT last_run_at FROM cron_runs WHERE job_name = 'job'"), time());
    }

    return $alive;
}

/**
 * The row pg_sms_enqueue() writes, from a checked message and the caller's
 * options; no database.
 *
 * A reference names what the message is about (order:438:received): letters,
 * digits and : . _ - /, at most 64. One that is not such a name is refused
 * rather than dropped, since dropping it would lose the guard against
 * queueing the same message twice.
 *
 * @param array  $check   a pg_sms_check() that passed
 * @param string $kind
 * @param array  $options reference, send_after, expires_at
 * @param int    $now
 * @return array created_at, send_after, expires_at, status, kind, recipient,
 *               body, reference (null for none); error alone when an option
 *               is refused
 */
function pg_sms_queue_row($check, $kind, $options, $now)
{
    $now = (int) $now;
    $options = is_array($options) ? $options : array();

    $reference = (isset($options['reference']) && is_scalar($options['reference'])) ? trim((string) $options['reference']) : '';

    if (($reference !== '') && !preg_match('#^[A-Za-z0-9:._/-]{1,64}$#D', $reference)) {
        return array('error' => lang('The reference of an SMS message has at most 64 letters, digits and the characters : . _ - /'));
    }

    $send_after = isset($options['send_after']) ? max($now, (int) $options['send_after']) : $now;
    $expires_at = isset($options['expires_at']) ? max(0, (int) $options['expires_at']) : 0;

    if (($expires_at > 0) && ($expires_at <= $send_after)) {
        return array('error' => lang('The message would expire before it could be sent.'));
    }

    return array(
        'created_at' => $now,
        'send_after' => $send_after,
        'expires_at' => $expires_at,
        'status'     => 'queued',
        'kind'       => (string) $kind,
        'recipient'  => (string) $check['number'],
        'body'       => (string) $check['text'],
        'reference'  => ($reference === '') ? null : $reference,
    );
}

/**
 * Why the site queues no text message at all, whoever it is for.
 *
 * @return string '' when it does
 */
function pg_sms_site_refusal()
{
    if (function_exists('pg_demo') && pg_demo()) {
        return lang('No text message is sent from a demonstration site.');
    }

    if (!pg_sms_queue_ready()) {
        return lang('The SMS queue is not available yet; run the upgrade.');
    }

    return pg_sms_ready() ? '' : lang('SMS is not set up.');
}

/**
 * Puts one message in the queue for the general job (pg_sms_queue_run()).
 * This is what a request calls: it makes no network call and does not wait
 * for the provider. What pg_sms_send() would refuse is refused here, and so
 * is any message while SMS is not set up, so nothing collects in the queue
 * of a site without SMS.
 *
 * db_q() rather than db(): db() ends the request on a failed query,
 * and a request that only wanted to send a text message must not die because
 * the queue refused a row.
 *
 * @param string $to
 * @param string $text
 * @param string $kind    one of pg_sms_kinds()
 * @param array  $options reference (what the message is about; while its
 *                        row is kept, a second message with the same one is
 *                        not queued), send_after (not before this time),
 *                        expires_at (not after it; 0 for no limit)
 * @return array ok, row (the queue's id), duplicate (a message with this
 *               reference was already queued; row is that one), error
 */
function pg_sms_enqueue($to, $text, $kind, $options = array())
{
    $refused = array('ok' => false, 'row' => 0, 'duplicate' => false, 'error' => '');

    $check = pg_sms_check($to, $text, $kind);

    if (!$check['ok']) {
        $refused['error'] = $check['error'];
        return $refused;
    }

    $kinds = pg_sms_kinds();

    if ($kinds[$kind]) {
        $refusal = pg_sms_marketing_permission($check['number']);

        if ($refusal !== '') {
            $refused['error'] = $refusal;
            return $refused;
        }
    }

    $refusal = pg_sms_site_refusal();

    if ($refusal !== '') {
        $refused['error'] = $refusal;
        return $refused;
    }

    $row = pg_sms_queue_row($check, $kind, $options, time());

    if (isset($row['error'])) {
        $refused['error'] = $row['error'];
        return $refused;
    }

    $result = db_q(
        "INSERT INTO sms_outbox (created_at, send_after, expires_at, status, kind, recipient, body, reference)
        VALUES (?, ?, ?, 'queued', ?, ?, ?, ?)",
        array(
            (string) (int) $row['created_at'],
            (string) (int) $row['send_after'],
            (string) (int) $row['expires_at'],
            (string) $row['kind'],
            (string) $row['recipient'],
            (string) $row['body'],
            ($row['reference'] === null) ? null : (string) $row['reference'],
        ));

    if ($result !== false) {
        return array('ok' => true, 'row' => (int) mysqli_insert_id(db::$con), 'duplicate' => false, 'error' => '');
    }

    // ER_DUP_ENTRY on the reference: this message is already in the queue.
    if (($row['reference'] !== null) && ((int) mysqli_errno(db::$con) === 1062)) {
        $existing = (int) db_value("SELECT id FROM sms_outbox WHERE reference = '" . e($row['reference']) . "'");

        return array('ok' => true, 'row' => $existing, 'duplicate' => true, 'error' => '');
    }

    $refused['error'] = lang('The message could not be queued.');
    return $refused;
}

/**
 * What becomes of a claimed message after its send; no database.
 *
 * Sent: the provider took it. Queued again: only when the answer says
 * sending it again cannot deliver it twice (retry), on the mail queue's
 * ladder (pg_mail_backoff()), and only while the next attempt comes before
 * the message expires. Uncertain: the provider may have taken it although no
 * success came back; it is not sent again by itself. Failed: refused, given
 * up after the last attempt, or expired before it was sent.
 *
 * @param array      $row  attempts, send_after, expires_at
 * @param array|null $send pg_sms_send(); null when the message expired
 *                         before it was sent
 * @param int        $now
 * @return array status, attempts, send_after, sent_at, last_error,
 *               provider_id
 */
function pg_sms_queue_outcome($row, $send, $now)
{
    $now = (int) $now;
    $expires_at = (int) $row['expires_at'];

    $outcome = array(
        'status'      => 'failed',
        'attempts'    => (int) $row['attempts'],
        'send_after'  => (int) $row['send_after'],
        'sent_at'     => 0,
        'last_error'  => '',
        'provider_id' => '',
    );

    if ($send === null) {
        $outcome['last_error'] = lang('The message expired before it could be sent.');
        return $outcome;
    }

    $outcome['attempts']++;

    if (!empty($send['ok'])) {
        $outcome['status'] = 'sent';
        $outcome['sent_at'] = $now;
        $outcome['provider_id'] = (string) $send['id'];
        return $outcome;
    }

    $outcome['last_error'] = (string) $send['error'];

    if (!empty($send['uncertain'])) {
        $outcome['status'] = 'uncertain';
        return $outcome;
    }

    if (empty($send['retry'])) {
        return $outcome;
    }

    $wait = pg_mail_backoff($outcome['attempts']);

    if (($outcome['attempts'] >= pg_mail_max_attempts()) || ($wait === 0)) {
        return $outcome;
    }

    if (($expires_at > 0) && (($now + $wait) >= $expires_at)) {
        $outcome['last_error'] = lang(array(
            'string' => '{var:1} Not tried again: the message expires before the next attempt.',
            'vars'   => array((string) $send['error'])));
        return $outcome;
    }

    $outcome['status'] = 'queued';
    $outcome['send_after'] = $now + $wait;

    return $outcome;
}

/**
 * The order in which due messages are taken, one SQL condition on
 * sms_outbox.kind each: every service message before any marketing one. A
 * campaign queues one message per number at once and a run sends only a few,
 * so in plain queue order a sign-in code or an order message queued after a
 * campaign waited behind all of it and expired. Pure.
 *
 * @return array conditions, first lane first
 */
function pg_sms_queue_lanes()
{
    return array("(kind <> 'marketing')", "(kind = 'marketing')");
}

/**
 * How many marketing messages one queue pass sends at most. With the general
 * job every minute that is 21,600 in a campaign message's six hours
 * (pg_sms_campaign_expiry()); a provider's rate limit still answers with a
 * retry on the usual ladder.
 *
 * @return int
 */
function pg_sms_queue_marketing_per_pass()
{
    return 60;
}

/**
 * The lanes (pg_sms_queue_lanes()) one queue pass may still take from, in
 * order: none once its time budget is spent, only the service lane once it
 * sent its marketing messages (pg_sms_queue_marketing_per_pass()) or while
 * marketing waits, else both, service first. No database.
 *
 * @param int   $marketing_taken marketing messages handed to the provider in this pass
 * @param float $elapsed         seconds since the pass started
 * @param int   $seconds         the pass's time budget
 * @param bool  $marketing       false while marketing waits (maintenance mode, pg_cron_waits())
 * @return array SQL conditions
 */
function pg_sms_queue_pass_lanes($marketing_taken, $elapsed, $seconds, $marketing = true)
{
    if ((float) $elapsed >= (float) $seconds) {
        return array();
    }

    $lanes = pg_sms_queue_lanes();

    if (!$marketing || ((int) $marketing_taken >= pg_sms_queue_marketing_per_pass())) {
        return array($lanes[0]);
    }

    return $lanes;
}

/**
 * The next due message to send: the oldest of the first lane
 * (pg_sms_queue_lanes()) that has one.
 *
 * @param array|null $lanes the lanes to look in, pg_sms_queue_lanes() when null
 * @return int sms_outbox id, 0 when nothing is due
 */
function pg_sms_queue_next_id($lanes = null)
{
    foreach (($lanes === null) ? pg_sms_queue_lanes() : $lanes as $lane) {
        $id = (int) db_value(
            "SELECT id
            FROM sms_outbox
            WHERE
                (status = 'queued')
                AND (send_after <= UNIX_TIMESTAMP())
                AND " . $lane . "
            ORDER BY send_after, id
            LIMIT 1");

        if ($id) {
            return $id;
        }
    }

    return 0;
}

/**
 * How long the queue keeps a message that was sent.
 *
 * @return int seconds
 */
function pg_sms_queue_sent_kept()
{
    return 604800;
}

/**
 * Sends one queued message and records what became of it: a message of a
 * queue run (pg_sms_queue_run()), or a one-time code as the request that asked
 * for it ends (pg_sms_code_after_answer()).
 *
 * @param int    $id       sms_outbox id
 * @param string $provider pg_sms_provider(), recorded with the message
 * @return array|null status (pg_sms_queue_outcome()), kind, tried (false when
 *                    it had expired, which costs no provider call); null when
 *                    the message was not waiting: taken by another run, or
 *                    deleted
 */
function pg_sms_queue_send_row($id, $provider)
{
    $id = (int) $id;

    // Claimed before it is sent. The condition on status makes the UPDATE
    // the arbiter: InnoDB locks the row for the statement, so when two
    // runs overlap exactly one of them changes it, and the other sees no
    // affected row and moves on.
    db(
        "UPDATE sms_outbox
        SET status = 'sending', claimed_at = UNIX_TIMESTAMP()
        WHERE
            (id = '" . $id . "')
            AND (status = 'queued')");

    if (mysqli_affected_rows(db::$con) < 1) {
        return null;
    }

    $row = db_item("SELECT id, attempts, send_after, expires_at, kind, recipient, body, reference FROM sms_outbox WHERE id = '" . $id . "'");

    // Deleted from the queue screen in the moment between.
    if (!is_array($row)) {
        return null;
    }

    $expired = ((int) $row['expires_at'] > 0) && ((int) $row['expires_at'] <= time());

    $send = $expired ? null : pg_sms_send(pg_sms_dial($row['recipient']), $row['body'], $row['kind'], true);

    $outcome = pg_sms_queue_outcome($row, $send, time());

    db(
        "UPDATE sms_outbox
        SET
            status = '" . e($outcome['status']) . "',
            attempts = '" . (int) $outcome['attempts'] . "',
            send_after = '" . (int) $outcome['send_after'] . "',
            sent_at = '" . (int) $outcome['sent_at'] . "',
            last_error = '" . e(pg_mail_clip($outcome['last_error'], 500)) . "',
            provider = '" . e(($send === null) ? '' : pg_mail_clip($provider, 32)) . "',
            provider_id = '" . e(pg_mail_clip($outcome['provider_id'], 64)) . "',
            claimed_at = 0
        WHERE id = '" . $id . "'");

    // A Workspace answer's message learns how it went (sms_reply.php).
    if (($row['kind'] === 'reply') && in_array($outcome['status'], array('sent', 'failed', 'uncertain'), true)) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/sms_reply.php');
        pg_sms_reply_outcome($id, (string) $row['reference'], $outcome['status'], (string) $outcome['last_error']);
    }

    $answer = array('status' => $outcome['status'], 'kind' => (string) $row['kind'], 'tried' => ($send !== null));

    if ($outcome['status'] === 'sent') {
        // An automation flow's reminder of a left cart is a touch of it.
        if (strpos((string) $row['reference'], 'flow:') === 0) {
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/cart_recovery_flow.php');
            pg_cart_recovery_flow_queue_sent((string) $row['reference'], 'sms', (int) $outcome['sent_at']);
        }

        return $answer;
    }

    if ($outcome['status'] === 'uncertain') {
        log_activity(lang(array(
            'string' => 'The SMS provider may have taken a text message to +{var:1}; it is not sent again by itself: {var:2}',
            'vars'   => array($row['recipient'], $outcome['last_error']),
        )), 'UNKNOWN');
    } elseif (($outcome['status'] === 'failed') && !$expired) {
        log_activity(lang(array(
            'string' => 'A text message to +{var:1} was not sent: {var:2}',
            'vars'   => array($row['recipient'], $outcome['last_error']),
        )), 'UNKNOWN');
    }

    return $answer;
}

/**
 * Sends what is due in the queue. Called by job.php on every run and by the
 * Run now button of the queue screen. Bounded by wall-clock time, so a
 * provider that does not answer, which costs its timeout per message, does
 * not hold the general job past its next tick; marketing messages also by
 * a count a pass (pg_sms_queue_pass_lanes()), service messages first.
 *
 * @param int  $seconds
 * @param bool $marketing false leaves the marketing lane alone (maintenance
 *                        mode, pg_cron_waits()); its rows stay queued
 * @return array sent, failed (sends that did not get through in this run,
 *               tried again later or not)
 */
function pg_sms_queue_run($seconds = 15, $marketing = true)
{
    $result = array('sent' => 0, 'failed' => 0);

    if (!pg_sms_queue_ready()) {
        return $result;
    }

    // An empty queue, the case of every site that sends no SMS, costs this
    // one read.
    if (!db_value("SELECT id FROM sms_outbox LIMIT 1")) {
        return $result;
    }

    // A run that stopped while sending (a fatal error, a killed process)
    // leaves its row in 'sending'. Unlike an e-mail it is not queued again:
    // the provider may have taken the message. Fifteen minutes is far longer
    // than a send takes.
    $stuck_before = time() - 900;
    $stuck_error = pg_mail_clip(lang('The run that was sending this message stopped before the provider\'s answer was recorded, so it may have been sent.'), 500);

    // A Workspace answer among them learns it too, below: otherwise its item
    // reads as waiting in the queue for good.
    $stuck_replies = db_items(
        "SELECT id, reference
        FROM sms_outbox
        WHERE
            (status = 'sending')
            AND (kind = 'reply')
            AND (claimed_at < " . $stuck_before . ")");

    db(
        "UPDATE sms_outbox
        SET
            status = 'uncertain',
            claimed_at = 0,
            last_error = '" . e($stuck_error) . "'
        WHERE
            (status = 'sending')
            AND (claimed_at < " . $stuck_before . ")");

    if (is_array($stuck_replies) && $stuck_replies) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/sms_reply.php');

        foreach ($stuck_replies as $stuck) {
            pg_sms_reply_outcome((int) $stuck['id'], (string) $stuck['reference'], 'uncertain', $stuck_error);
        }
    }

    $provider = pg_sms_provider();

    $started = microtime(true);
    $marketing_taken = 0;

    while (true) {

        $lanes = pg_sms_queue_pass_lanes($marketing_taken, microtime(true) - $started, (int) $seconds, $marketing);

        if (!$lanes) {
            break;
        }

        $id = pg_sms_queue_next_id($lanes);

        if (!$id) {
            break;
        }

        $sent = pg_sms_queue_send_row($id, $provider);

        // Another run took it, or it was deleted from the queue screen in the
        // moment between.
        if ($sent === null) {
            continue;
        }

        // An expired row costs no provider call, so it does not use up the
        // pass's marketing messages.
        if ($sent['tried'] && ($sent['kind'] === 'marketing')) {
            $marketing_taken++;
        }

        $result[($sent['status'] === 'sent') ? 'sent' : 'failed']++;
    }

    // Sent messages are kept a week and the others a month, as the mail queue
    // keeps its rows, so the queue screen can show what happened; then they
    // are swept.
    db("DELETE FROM sms_outbox WHERE (status = 'sent') AND (sent_at < " . (time() - pg_sms_queue_sent_kept()) . ")");
    db("DELETE FROM sms_outbox WHERE (status IN ('failed', 'uncertain')) AND (created_at < " . (time() - 2592000) . ")");

    return $result;
}

/**
 * Sends a message on the next run: one waiting for a later attempt, one that
 * failed, or one whose outcome was uncertain (after the operator checked with
 * the provider that it did not arrive). One being sent, one that was sent and
 * one past its expiry are left alone.
 *
 * @param int $id
 * @return bool whether the message was put back in the queue
 */
function pg_sms_queue_retry($id)
{
    db(
        "UPDATE sms_outbox
        SET status = 'queued', send_after = 0, attempts = 0, claimed_at = 0
        WHERE
            (id = '" . (int) $id . "')
            AND (status IN ('queued', 'failed', 'uncertain'))
            AND ((expires_at = 0) OR (expires_at > UNIX_TIMESTAMP()))");

    return mysqli_affected_rows(db::$con) > 0;
}

/**
 * Removes a message from the queue, sent or not; a Workspace answer that had
 * not left is told it failed (pg_sms_queue_delete_outcome()).
 *
 * @param int $id
 * @return bool whether a message was removed
 */
function pg_sms_queue_delete($id)
{
    $id = (int) $id;
    $row = db_item("SELECT status, kind, reference FROM sms_outbox WHERE id = '" . $id . "'");

    db("DELETE FROM sms_outbox WHERE id = '" . $id . "'");

    if (mysqli_affected_rows(db::$con) <= 0) {
        return false;
    }

    // A Workspace answer that had not left reads Not sent, with Send again,
    // instead of waiting in a queue it is no longer in.
    if (pg_sms_queue_delete_outcome($row) !== '') {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/sms_reply.php');
        pg_sms_reply_outcome($id, (string) $row['reference'], 'failed', lang('It was deleted from the queue before it was sent.'));
    }

    return true;
}

/**
 * The outcome a deleted SMS or WhatsApp queue row tells its Workspace answer,
 * '' for none: an answer (kind reply) still waiting or being sent will never
 * leave once its row is gone, so it ends failed; a sent, failed or uncertain
 * row has told its answer already. Pure.
 *
 * @param array|null $row status, kind
 * @return string failed | ''
 */
function pg_sms_queue_delete_outcome($row)
{
    if (!is_array($row) || ((string) ($row['kind'] ?? '') !== 'reply')) {
        return '';
    }

    return in_array((string) ($row['status'] ?? ''), array('queued', 'sending'), true) ? 'failed' : '';
}

/**
 * Whether the queue screen has an SMS tab: SMS is set up, or the queue still
 * holds messages from when it was.
 *
 * @return bool
 */
function pg_sms_queue_shown()
{
    return pg_sms_queue_ready() && (pg_sms_ready() || (bool) db_value("SELECT id FROM sms_outbox LIMIT 1"));
}


/* ---------------------------------------------------------------------------
   Settings › Communication › SMS
   --------------------------------------------------------------------------- */

/**
 * A posted text field, '' when absent or not text.
 *
 * @param array  $post
 * @param string $name
 * @return string
 */
function pg_sms_post($post, $name)
{
    return (isset($post[$name]) && is_scalar($post[$name])) ? trim((string) $post[$name]) : '';
}

/**
 * Whether a sender can be one on a provider: the provider's pattern (Twilio:
 * a phone number or a Messaging Service SID), otherwise a sender name of at
 * most eleven characters with no control characters. The provider's list is
 * what says it is approved.
 *
 * @param string $sender
 * @param string $provider a pg_sms_providers() key; '' for a sender name
 * @return bool
 */
function pg_sms_sender_valid($sender, $provider = '')
{
    $sender = (string) $sender;
    $definition = pg_sms_provider_definition($provider);

    if (($definition !== null) && ($definition['sender_pattern'] !== '')) {
        return (bool) preg_match($definition['sender_pattern'], $sender);
    }

    return ($sender !== '') && (mb_strlen($sender, 'UTF-8') <= 11) && !preg_match('/[\x00-\x1F\x7F]/', $sender);
}

/**
 * A typed sender as it is checked and stored: a phone number copied with
 * spaces or dashes loses them where the provider says so (sender_compact).
 *
 * @param string $sender
 * @param string $provider
 * @return string
 */
function pg_sms_sender_typed($sender, $provider)
{
    $definition = pg_sms_provider_definition($provider);

    if (($definition !== null) && $definition['sender_compact']) {
        return (string) preg_replace('/[\s\-.()]+/u', '', (string) $sender);
    }

    return (string) $sender;
}

/**
 * The provider the SMS card's select shows: the one sending, otherwise the
 * first with a stored account, otherwise the first.
 *
 * @return string
 */
function pg_sms_settings_provider()
{
    $active = pg_sms_provider();

    if ($active !== '') {
        return $active;
    }

    foreach (array_keys(pg_sms_providers()) as $provider) {
        if (pg_sms_app($provider)['user'] !== '') {
            return $provider;
        }
    }

    $providers = array_keys(pg_sms_providers());

    return $providers[0];
}

/**
 * The address of a provider's page on Connections, where its account is
 * kept, returning to the SMS card.
 *
 * @param string $provider
 * @return string
 */
function pg_sms_connections_url($provider)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/connections_screen.php');

    return (defined('PATH') ? PATH : '') . (defined('SOFTWARE_DIRECTORY') ? SOFTWARE_DIRECTORY : '')
        . '/' . pg_connections_lead_url((string) $provider, 'contact', 'pgset-sms');
}

/**
 * One provider's connection on the SMS card: its state and the way to its
 * page on Connections. A provider is connected when its account has what a
 * message needs; only then can the card's switch send through it. Pure.
 *
 * @param string $provider
 * @param array  $definition pg_sms_providers() entry
 * @param array  $app        pg_sms_app()
 * @param bool   $shown      the select names it
 * @return string HTML
 */
function pg_sms_settings_connection_html($provider, $definition, $app, $shown)
{
    $connected = pg_sms_app_complete($app);

    if ($connected) {
        $line = lang('The account is kept on the provider\'s page of Connections.');
    } elseif (($app['user'] !== '') && $app['password_stored'] && ($app['password'] === '')) {
        $line = lang('The stored password cannot be read with this site\'s encryption key. Enter it again on the provider\'s page of Connections.');
    } else {
        $line = lang('This provider is not connected, so SMS cannot be switched on with it. Connect it on its page of Connections.');
    }

    return '
                                        <div class="col-12" id="pgsub-sms-' . h($provider) . '-connection" data-sms-provider="' . h($provider) . '" data-sms-connected="' . ($connected ? '1' : '0') . '"' . ($shown ? '' : ' hidden') . '>
                                            <div class="d-flex flex-column align-items-start gap-2">
                                                <div class="d-flex flex-wrap align-items-center gap-3"><span class="fw-semibold">' . h(lang(array('string' => '{var:1} connection', 'vars' => $definition['label']))) . '</span>' . ($connected
                                                    ? '<span class="pg-pill pg-tone-teal">' . h(lang('Connected')) . '</span>'
                                                    : '<span class="pg-pill pg-tone-gray">' . h(lang('Not connected')) . '</span>') . '</div>
                                                <div class="form-text mt-0">' . h($line) . '</div>
                                                <a class="pg-button pg-button-quiet pg-button-sm" href="' . h(pg_sms_connections_url($provider)) . '">' . h($connected ? lang('Manage in Connections') : lang('Connect in Connections')) . '</a>
                                            </div>
                                        </div>';
}

/**
 * The fields of the SMS card: the switch, the provider it sends through and
 * that provider's connection, the Workspace channel. No account: each
 * provider's is kept on its page of Connections. The switch cannot be
 * turned on while the chosen provider is not connected
 * (pg_sms_settings_script()).
 *
 * @return string
 */
function pg_sms_settings_fields()
{
    $shown = pg_sms_settings_provider();
    $apps = array();

    foreach (array_keys(pg_sms_providers()) as $provider) {
        $apps[$provider] = pg_sms_app($provider);
    }

    $enabled = $apps[$shown]['enabled'];
    $connected = pg_sms_app_complete($apps[$shown]);
    $warning = '';

    if ($enabled && !$connected) {
        $warning = lang('SMS is switched on but cannot send: the provider is not connected. Connect it in Connections.');
    }

    // Messages go out through the general job; without it they only wait.
    if (($warning === '') && $enabled && pg_sms_queue_ready() && !pg_sms_job_alive()) {
        $warning = lang('The general job has not run in the last 15 minutes, so text messages wait in the queue until it runs. Schedule it in Site Settings › Updates and maintenance › Scheduled jobs.');
    }

    $options = '';

    foreach (pg_sms_providers() as $key => $definition) {
        $options .= '<option value="' . h($key) . '"' . (($key === $shown) ? ' selected="selected"' : '') . '>' . h($definition['label']) . '</option>';
    }

    $html = '
                                        <div class="col-12" id="sms_enabled_cell">
                                            <div class="d-flex align-items-center gap-5">
                                                <input type="checkbox" class="pg-switch" name="sms_enabled" id="sms_enabled" data-pg-feedback-in="sms_enabled_cell" value="1" aria-describedby="sms_enabled_help"' . ($enabled ? ' checked="checked"' : '') . ((!$enabled && !$connected) ? ' disabled="disabled"' : '') . '/>
                                                <label class="pg-text-2" for="sms_enabled">' . lang('Send SMS') . '</label>
                                            </div>
                                            <p class="pg-field-help pg-text-meta fg-secondary mb-0" id="sms_enabled_help">' . lang('Text messages through an SMS provider account of the site. Transactional messages carry no promotion; a marketing message goes only to a number whose owner consented to it, with the sender identity and type label set under SMS messages.') . '</p>
                                        </div>';

    if ($warning !== '') {
        $html .= '
                                        <div class="col-12"><div class="alert theme-warning mb-0">' . h($warning) . '</div></div>';
    }

    $html .= '
                                        <div class="pg-f-md">
                                            <label for="sms_provider" class="form-label">' . lang('Provider') . '</label>
                                            <select name="sms_provider" id="sms_provider" class="form-control">' . $options . '</select>
                                        </div>';

    foreach (pg_sms_providers() as $key => $definition) {
        $html .= pg_sms_settings_connection_html($key, $definition, $apps[$key], $key === $shown);
    }

    // Customers' SMS into a channel: one field, whichever provider brings
    // them, so the posted form holds one sms_channel.
    if (function_exists('pg_sms_channel_field')) {
        $html .= pg_sms_channel_field(defined('USER_ID') ? USER_ID : 0);
    }

    if (pg_sms_queue_ready()) {
        $html .= '
                                        <div class="col-12 form-text">' . lang(array(
                                            'string' => 'Messages wait in a queue that the scheduled general job sends; they are listed under {var:1}.',
                                            'vars'   => array('<a href="' . h(PATH . SOFTWARE_DIRECTORY . '/mail_queue.php?tab=sms') . '">' . h(lang('Communication') . ' › ' . lang('Sends')) . '</a>'))) . '</div>';
    }

    return $html;
}

/**
 * The SMS card's script: shows the connection of the provider the select
 * names (data-sms-provider) and hides the others; the switch cannot be
 * turned on while that provider is not connected, and one that is on can
 * always be turned off. It knows no provider, so a new one needs nothing
 * here.
 *
 * @return string
 */
function pg_sms_settings_script()
{
    return '
    <script>
        (function () {
            var select = document.getElementById("sms_provider");
            var toggle = document.getElementById("sms_enabled");

            if (!select) {
                return;
            }

            function sync() {
                var connected = false;

                Array.prototype.forEach.call(document.querySelectorAll("[data-sms-provider]"), function (pane) {
                    var chosen = pane.getAttribute("data-sms-provider") === select.value;

                    pane.hidden = !chosen;

                    if (chosen) {
                        connected = pane.getAttribute("data-sms-connected") === "1";
                    }
                });

                if (toggle) {
                    toggle.disabled = !connected && !toggle.checked;
                }
            }

            select.addEventListener("change", sync);

            if (toggle) {
                toggle.addEventListener("change", sync);
            }

            sync();
        })();
    </script>';
}

/**
 * What a post of the SMS card asks for: the switch and the provider it
 * sends through, decided from the post and the stored accounts alone. No
 * account is written or removed here: each is kept on its provider's page
 * of Connections, and one not chosen stays stored, off.
 *
 * Only a change is written, so a site whose SMS is on keeps it on whatever
 * else the Communication pane saves, an account this site can no longer
 * read included.
 *
 * @param array $post
 * @param array $apps provider => pg_sms_app()
 * @return array|null provider, enabled, action ('none' or 'switch'), marks
 *                    (field => sentence); null when the post has no SMS
 *                    card
 */
function pg_sms_switch_decide($post, $apps)
{
    if (!isset($post['sms_provider'])) {
        return null;
    }

    $provider = pg_sms_post($post, 'sms_provider');

    if (($provider === '') || !isset($apps[$provider]) || (pg_sms_provider_definition($provider) === null)) {
        return null;
    }

    $decision = array(
        'provider' => $provider,
        'enabled'  => !empty($post['sms_enabled']),
        'action'   => 'none',
        'marks'    => array(),
    );

    $others_on = false;

    foreach ($apps as $key => $app) {
        if (($key !== $provider) && !empty($app['enabled'])) {
            $others_on = true;
        }
    }

    if (!$decision['enabled']) {
        if (!empty($apps[$provider]['enabled']) || $others_on) {
            $decision['action'] = 'switch';
        }

        return $decision;
    }

    if (!empty($apps[$provider]['enabled']) && !$others_on) {
        return $decision;
    }

    if (!pg_sms_app_complete($apps[$provider])) {
        $decision['marks']['sms_enabled'] = lang(array(
            'string' => '{var:1} is not connected. Connect it in Connections, then switch SMS on.',
            'vars'   => array(h(pg_sms_provider_definition($provider)['label']))));

        return $decision;
    }

    $decision['action'] = 'switch';

    return $decision;
}

/**
 * Checks the SMS card's switch before the Communication settings are
 * written; a refusal is marked on the switch, so nothing of the category is
 * written.
 *
 * @param array    $post     $_POST
 * @param liveform $liveform
 * @return array|null what pg_sms_switch_save() writes; null when the posted
 *                    pane had no SMS card
 */
function pg_sms_switch_check($post, $liveform)
{
    $apps = array();

    foreach (array_keys(pg_sms_providers()) as $provider) {
        $apps[$provider] = pg_sms_app($provider);
    }

    $decision = pg_sms_switch_decide($post, $apps);

    if ($decision === null) {
        return null;
    }

    foreach ($decision['marks'] as $field => $sentence) {
        $liveform->mark_error($field, $sentence);
    }

    return $decision;
}

/**
 * Writes the SMS card's switch: the chosen provider on, every other one
 * off. Only the switch is written; every stored account stays.
 *
 * @param array|null $decision pg_sms_switch_check()
 * @param int        $user_id
 */
function pg_sms_switch_save($decision, $user_id)
{
    if (!is_array($decision) || ($decision['action'] !== 'switch')) {
        return;
    }

    foreach (array_keys(pg_sms_providers()) as $provider) {
        $on = ($decision['enabled'] && ($provider === $decision['provider'])) ? 1 : 0;

        db("UPDATE connect_apps
            SET
                enabled = '" . $on . "',
                updated_user_id = '" . (int) $user_id . "',
                updated_timestamp = UNIX_TIMESTAMP()
            WHERE
                provider = '" . e(pg_sms_app_key($provider)) . "'
                AND enabled <> '" . $on . "'");
    }
}

/**
 * One provider's account fields, in the look of its page on Connections.
 * After a refused save the page's liveform holds what was typed (never the
 * password, pg_sms_account_keep_typed()) and the refused fields, each drawn
 * marked with its sentence below it.
 *
 * @param string        $provider
 * @param array         $definition
 * @param array         $app      pg_sms_app()
 * @param liveform|null $liveform the page's form, null for none
 * @return string
 */
function pg_sms_settings_account_fields($provider, $definition, $app, $liveform = null)
{
    $name = 'sms_' . $provider . '_';

    // "Stored" only for a password this site can still read; the page's
    // warning says what to do with one it cannot.
    $placeholder = ($app['password_stored'] && ($app['password'] !== ''))
        ? ' placeholder="' . h(lang('Stored. Leave empty to keep it.')) . '"'
        : '';

    return '
				<p class="pg-field-help mt-0 mb-0">' . $definition['help'] . '</p>
				<div>
					<label class="pg-field-label" for="' . h($name) . 'user">' . h($definition['user_label']) . '</label>
					<input type="text" name="' . h($name) . 'user" id="' . h($name) . 'user" class="pg-input' . pg_sms_field_mark($liveform, $name . 'user') . '" value="' . h(pg_sms_field_kept($liveform, $name . 'user', $app['user'])) . '" maxlength="255" autocomplete="off"' . pg_sms_field_described($liveform, $name . 'user') . '>
					' . pg_sms_field_feedback($liveform, $name . 'user') . '
				</div>
				<div>
					<label class="pg-field-label" for="' . h($name) . 'password">' . h($definition['password_label']) . '</label>
					<input type="password" name="' . h($name) . 'password" id="' . h($name) . 'password" class="pg-input' . pg_sms_field_mark($liveform, $name . 'password') . '" value="" maxlength="255" autocomplete="new-password"' . $placeholder . pg_sms_field_described($liveform, $name . 'password') . '>
					' . pg_sms_field_feedback($liveform, $name . 'password') . '
				</div>
				<div>
					<label class="pg-field-label" for="' . h($name) . 'sender">' . h($definition['sender_label']) . '</label>
					<input type="text" name="' . h($name) . 'sender" id="' . h($name) . 'sender" class="pg-input' . pg_sms_field_mark($liveform, $name . 'sender') . '" value="' . h(pg_sms_field_kept($liveform, $name . 'sender', $app['sender'])) . '" maxlength="' . (int) $definition['sender_maxlength'] . '" autocomplete="off"' . pg_sms_field_described($liveform, $name . 'sender') . '>
					' . pg_sms_field_feedback($liveform, $name . 'sender') . '
				</div>';
}

/**
 * The value a field of a provider's page shows: what the refused post kept
 * in the page's form, otherwise $stored.
 *
 * @param liveform|null $liveform
 * @param string        $field
 * @param string        $stored
 * @return string
 */
function pg_sms_field_kept($liveform, $field, $stored)
{
    $kept = $liveform ? $liveform->get_field_value($field) : null;

    return ($kept !== null) ? (string) $kept : (string) $stored;
}

/**
 * ' is-invalid' for a field the refused post marked, '' otherwise.
 *
 * @param liveform|null $liveform
 * @param string        $field
 * @return string
 */
function pg_sms_field_mark($liveform, $field)
{
    return ($liveform && $liveform->check_field_error($field)) ? ' is-invalid' : '';
}

/**
 * A marked field's aria-describedby attribute naming its sentence, '' for
 * one not marked.
 *
 * @param liveform|null $liveform
 * @param string        $field
 * @return string
 */
function pg_sms_field_described($liveform, $field)
{
    return ($liveform && $liveform->check_field_error($field)) ? ' aria-describedby="' . h($field) . '-error"' : '';
}

/**
 * The sentence drawn below a marked field, '' for one not marked.
 *
 * @param liveform|null $liveform
 * @param string        $field
 * @return string
 */
function pg_sms_field_feedback($liveform, $field)
{
    return $liveform ? $liveform->field_feedback($field, $field . '-error') : '';
}

/**
 * Test Number on a provider's page: what the refused post kept, marked when
 * it was the number that was refused.
 *
 * @param liveform|null $liveform
 * @return string
 */
function pg_sms_settings_test_field($liveform = null)
{
    $invalid = ($liveform && $liveform->check_field_error('sms_test_to'));

    return '
				<div>
					<label class="pg-field-label" for="sms_test_to">' . h(lang('Test Number')) . '</label>
					<input type="tel" name="sms_test_to" id="sms_test_to" class="pg-input' . ($invalid ? ' is-invalid' : '') . '" value="' . h(pg_sms_field_kept($liveform, 'sms_test_to', '')) . '" maxlength="30" autocomplete="off" inputmode="tel" aria-describedby="sms_test_to-help' . ($invalid ? ' sms_test_to-error' : '') . '">
					' . pg_sms_field_feedback($liveform, 'sms_test_to') . '
					<div class="pg-field-help" id="sms_test_to-help">' . h(lang('Save and try checks the account with the provider and, with a mobile number here, sends it a test message at once, which the provider charges.')) . '</div>
				</div>';
}

/**
 * The fields of "Connection details" on a provider's page of Connections,
 * drawn inside the page's form: the account (the password never drawn
 * back), the address Twilio posts customers' messages to, the test number,
 * "Save" and "Save and try".
 *
 * @param string        $provider
 * @param liveform|null $liveform the page's form: what a refused save kept
 *                                and marked
 * @return string
 */
function pg_sms_settings_page_fields($provider, $liveform = null)
{
    $definition = pg_sms_provider_definition($provider);
    $app = pg_sms_app($provider);
    $warning = pg_sms_settings_refusal();

    if (($warning === '') && $app['password_stored'] && ($app['password'] === '')) {
        $warning = lang('The stored password cannot be read with this site\'s encryption key. Enter it again.');
    }

    $html = ($warning !== '') ? '
				<div class="alert theme-warning small py-3 mb-0 text-break">' . h($warning) . '</div>' : '';

    $html .= pg_sms_settings_account_fields($provider, $definition, $app, $liveform)
        // The address a provider that posts customers' SMS is given
        // (includes/fn/sms_inbox.php).
        . (function_exists('pg_sms_webhook_field') ? pg_sms_webhook_field($provider) : '');

    $html .= pg_sms_settings_test_field($liveform) . '
				<div class="d-flex flex-wrap align-items-center gap-3">
					<button type="submit" name="submit_save" value="1" class="pg-button pg-button-sm pg-button-fill">' . h(lang('Save')) . '</button>
					<button type="submit" name="submit_try" value="1" class="pg-button pg-button-sm pg-button-quiet">' . h(lang('Save and try')) . '</button>
				</div>';

    return $html;
}

/**
 * What a post of a provider's page asks for, decided from the post and the
 * stored account alone: no database, no provider. pg_sms_account_check()
 * marks what this refuses and asks the provider when this says so.
 *
 * The switch is the SMS card's: an account saved here keeps it as it was,
 * so a provider not chosen stays off and the one sending keeps sending. A
 * changed account is asked about at the provider; "Save and try" asks about
 * an unchanged one too and reads the test number.
 *
 * @param array  $post
 * @param string $provider a pg_sms_providers() key
 * @param array  $before   pg_sms_app() of that provider
 * @param string $refusal  why no account can be kept here now (database not
 *                         upgraded, no encryption key), '' when one can
 * @return array provider, user, password (as typed), sender, enabled (as
 *               stored), action ('none' or 'save'), ask (whether the
 *               provider is to check the account), try, password_effective
 *               (the typed or the stored one), test_to (E.164 digits or ''),
 *               marks (field => sentence), notices
 */
function pg_sms_account_decide($post, $provider, $before, $refusal)
{
    $name = 'sms_' . $provider . '_';

    $decision = array(
        'provider'           => $provider,
        'user'               => pg_sms_post($post, $name . 'user'),
        'password'           => pg_sms_post($post, $name . 'password'),
        'sender'             => pg_sms_sender_typed(pg_sms_post($post, $name . 'sender'), $provider),
        'enabled'            => (bool) $before['enabled'],
        'action'             => 'none',
        'ask'                => false,
        'try'                => !empty($post['submit_try']),
        'password_effective' => '',
        'test_to'            => '',
        'marks'              => array(),
        'notices'            => array(),
    );

    // The test number is read only by "Save and try"; Enter in a field
    // presses "Save", the form's first button.
    if ($decision['try'] && (pg_sms_post($post, 'sms_test_to') !== '')) {
        $decision['test_to'] = pg_sms_number(pg_sms_post($post, 'sms_test_to'));

        if ($decision['test_to'] === '') {
            $decision['marks']['sms_test_to'] = lang('This is not a mobile number an SMS can be sent to.');
        }
    }

    $unchanged = ($decision['user'] === $before['user'])
        && ($decision['password'] === '')
        && ($decision['sender'] === $before['sender']);

    if ($unchanged && !$decision['try']) {
        return $decision;
    }

    if ($refusal !== '') {
        $decision['marks'][$name . 'user'] = $refusal;
        return $decision;
    }

    $decision['password_effective'] = ($decision['password'] !== '') ? $decision['password'] : $before['password'];
    $definition = pg_sms_provider_definition($provider);

    if ($decision['user'] === '') {
        $decision['marks'][$name . 'user'] = lang(array('string' => '{var:1} is required.', 'vars' => array(h($definition['user_label']))));
    }

    if ($decision['password_effective'] === '') {
        $decision['marks'][$name . 'password'] = $before['password_stored']
            ? lang('The stored password cannot be read with this site\'s encryption key. Enter it again.')
            : lang(array('string' => '{var:1} is required.', 'vars' => array(h($definition['password_label']))));
    }

    if ($decision['sender'] === '') {
        $decision['marks'][$name . 'sender'] = lang(array('string' => '{var:1} is required.', 'vars' => array(h($definition['sender_label']))));
    } elseif (!pg_sms_sender_valid($decision['sender'], $provider)) {
        $decision['marks'][$name . 'sender'] = $definition['sender_error'];
    }

    if (!$unchanged) {
        $decision['action'] = 'save';
    }

    $decision['ask'] = !$decision['marks'];

    return $decision;
}

/**
 * Why no SMS account can be set up on this site now, '' when one can. A
 * demonstration site, which anyone can sign in to, takes none: it would keep
 * what visitors type and ask the provider about it.
 *
 * @return string
 */
function pg_sms_settings_refusal()
{
    if (function_exists('pg_demo') && pg_demo()) {
        return lang('This is a demonstration site: no SMS provider can be set up here.');
    }

    if (!pg_connect_schema_ready()) {
        return lang('The database has not been upgraded yet. Run the software update first.');
    }

    if (!pg_connect_can_seal()) {
        return lang('This site has no encryption key, so it cannot keep the password of an SMS account.');
    }

    return '';
}

/**
 * Checks a post of a provider's page and asks the provider about the
 * account when pg_sms_account_decide() says so. A refusal is marked on its
 * field, so nothing is written.
 *
 * @param array    $post     $_POST
 * @param string   $provider a pg_sms_providers() key
 * @param liveform $liveform
 * @return array what pg_sms_account_save() writes
 */
function pg_sms_account_check($post, $provider, $liveform)
{
    $decision = pg_sms_account_decide($post, $provider, pg_sms_app($provider), pg_sms_settings_refusal());

    foreach ($decision['marks'] as $field => $sentence) {
        $liveform->mark_error($field, $sentence);
    }

    if (!$decision['ask'] || $liveform->check_form_errors()) {
        if ($liveform->check_form_errors()) {
            pg_sms_account_keep_typed($post, $provider, $liveform);
        }

        return $decision;
    }

    $name = 'sms_' . $provider . '_';
    $label = h(pg_sms_provider_definition($provider)['label']);

    $check = pg_sms_senders($provider, array(
        'user'     => $decision['user'],
        'password' => $decision['password_effective'],
        'sender'   => $decision['sender']));

    if ($check['ok']) {
        $approved = pg_sms_sender_approved($provider, $decision['sender'], $check['senders'], $decision['user']);

        if ($approved !== '') {
            // An approved spelling that differs from the stored one is
            // written, also by "Save and try" on an unchanged account.
            if ($approved !== $decision['sender']) {
                $decision['action'] = 'save';
            }

            $decision['sender'] = $approved;

            if ($decision['try']) {
                $decision['notices'][] = lang(array(
                    'string' => '{var:1} accepted the account and the sender {var:2}.',
                    'vars'   => array($label, h($approved))));
            }
        } elseif ($check['senders']) {
            $liveform->mark_error($name . 'sender', lang(array(
                'string' => 'The sender name {var:1} is not approved on this {var:2} account. Approved sender names: {var:3}',
                'vars'   => array(h($decision['sender']), $label, h(implode(', ', $check['senders']))))));
        } else {
            $liveform->mark_error($name . 'sender', lang(array(
                'string' => 'This {var:1} account has no approved sender name yet.',
                'vars'   => array($label))));
        }
    } elseif ($check['refused']) {
        $liveform->mark_error($name . pg_sms_refused_field($provider, $check['code']), h($check['error']));
    } elseif ($decision['action'] === 'save') {
        // The provider could not be asked (no answer, an unreadable one, an
        // outage, a limit): the account is kept unchecked rather than
        // refused for it.
        $decision['notices'][] = lang(array(
            'string' => 'The SMS account was saved without being checked: {var:1}',
            'vars'   => array(h($check['error']))));
    } else {
        $decision['notices'][] = lang(array(
            'string' => 'The account could not be checked: {var:1}',
            'vars'   => array(h($check['error']))));
    }

    if ($liveform->check_form_errors()) {
        pg_sms_account_keep_typed($post, $provider, $liveform);
    }

    return $decision;
}

/**
 * Keeps what a refused post of a provider's page typed, for the page drawn
 * after it: the user, the sender and the test number as typed. The password
 * is never kept, so it is in no session and drawn back nowhere.
 *
 * @param array    $post     $_POST
 * @param string   $provider a pg_sms_providers() key
 * @param liveform $liveform
 */
function pg_sms_account_keep_typed($post, $provider, $liveform)
{
    $name = 'sms_' . $provider . '_';

    foreach (array($name . 'user', $name . 'sender', 'sms_test_to') as $field) {
        $liveform->assign_field_value($field, pg_sms_post($post, $field));
    }
}

/**
 * Writes what pg_sms_account_check() decided, keeping the switch as it was,
 * then sends the test message when one was asked for. Runs only when
 * nothing was refused.
 *
 * @param array    $decision
 * @param int      $user_id
 * @param liveform $liveform
 * @return bool whether the account was written
 */
function pg_sms_account_save($decision, $user_id, $liveform)
{
    $saved = false;

    if ($decision['action'] === 'save') {
        $saved = (bool) pg_connect_app_save(
            pg_sms_app_key($decision['provider']),
            $decision['user'],
            ($decision['password'] !== '') ? $decision['password'] : null,
            array('sender' => $decision['sender']),
            $decision['enabled'],
            $user_id);
    }

    foreach ($decision['notices'] as $notice) {
        $liveform->add_notice($notice);
    }

    if ($decision['test_to'] !== '') {
        pg_sms_settings_test($decision['test_to'], $liveform, $decision['provider']);
    }

    return $saved;
}

/**
 * Removes a provider's account from this site (Disconnect on its page).
 * When it was the one sending, SMS stops.
 *
 * @param string $provider
 */
function pg_sms_account_forget($provider)
{
    if (pg_sms_provider_definition($provider) !== null) {
        db("DELETE FROM connect_apps WHERE provider = '" . e(pg_sms_app_key($provider)) . "'");
    }
}

/**
 * Sends a test message.
 *
 * @param string   $number   pg_sms_number()
 * @param liveform $liveform
 * @param string   $provider the provider to send through, connected
 *                           whether or not it is the one SMS sends with;
 *                           '' for that one
 */
function pg_sms_settings_test($number, $liveform, $provider = '')
{
    if ($provider === '') {
        $provider = pg_sms_provider();
    } elseif (!pg_sms_app_complete(pg_sms_app($provider))) {
        $provider = '';
    }

    if ($provider === '') {
        $liveform->add_notice(lang('The test message was not sent: SMS is not set up.'));
        return;
    }

    // Every test is a paid message: a ceiling per site and clock hour,
    // counted in the firewall's rate buckets (fails open when they are not
    // there). Every press counts, a refused one too.
    if (function_exists('waf_rate_exceeded') && isset(db::$con) && db::$con
        && waf_rate_exceeded('site', 'sms-test', 10, 3600)) {
        $liveform->add_notice(lang('The test message was not sent: the limit of ten tests an hour was reached. Try again in the next hour.'));
        return;
    }

    $result = pg_sms_send(pg_sms_dial($number), lang(array(
        'string' => 'Test message from {var:1}. SMS sending works.',
        'vars'   => array(HOSTNAME_SETTING))), 'test', false, $provider);

    if ($result['ok']) {
        $liveform->add_notice(lang(array(
            'string' => '{var:1} accepted the test message to {var:2} (job {var:3}). It may take a minute to arrive.',
            'vars'   => array(h(pg_sms_provider_definition($provider)['label']), '+' . $number, h($result['id'])))));
    } else {
        $liveform->add_notice(lang(array(
            'string' => 'The test message was not sent: {var:1}',
            'vars'   => array(h($result['error'])))));
    }
}
