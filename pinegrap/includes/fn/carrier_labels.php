<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Carrier labels - the contract every label driver keeps, its settings and
 * the one door to it.
 *
 * A label service (a shipping aggregator, a carrier's own API) is a driver:
 * a file under includes/shipping/<key>.php listed in pg_label_builtin_drivers(),
 * or a file an add-on registers with pg_label_driver_register(). The driver is
 * a set of functions with one prefix, pg_label_<key>_, the way the payment
 * and SMS layers work: what is not defined is not supported, and
 * pg_label_can() says so before anyone tries. Callers never call a driver
 * function by name; they go through pg_label_call(), which loads the driver,
 * catches what it throws and hands back an answer of one fixed shape.
 *
 *   pg_label_<key>_info()                      required: carriers (the
 *                                              pg_shipping_carriers() keys the
 *                                              service ships with) and formats
 *                                              (pdf, zpl, svg) of its labels;
 *                                              optional services (the service's
 *                                              own codes, code => name)
 *   pg_label_<key>_fields()                    the account fields the Shipping
 *                                              card asks for (the field shape of
 *                                              pg_payment_fields_normalize())
 *   pg_label_<key>_test($account)              sign in and read something
 *                                              harmless: the settings' test
 *   pg_label_<key>_create($shipment, $account) open a shipment: label, barcode,
 *                                              tracking number
 *   pg_label_<key>_label($reference, $format, $account)
 *                                              the label of a shipment again
 *   pg_label_<key>_cancel($reference, $account)
 *                                              cancel a shipment not yet picked up
 *   pg_label_<key>_track($reference, $account) where a shipment is now
 *   pg_label_<key>_pickup($request, $account)  ask the carrier to collect
 *   pg_label_<key>_rate($shipment, $account)   what the services would charge
 *                                              for the shipment's parcel: quotes
 *
 * $account is the driver's settings (field => text, secrets included) read by
 * the caller (pg_label_account()); a driver never reads the database, the
 * request or the session, and never writes an order or a shipment row. The
 * caller records what it answers: tracking numbers only through
 * pg_shipment_record() (includes/fn/shipping.php), with the options
 * pg_label_shipment_options() builds, so a parcel row carries the same
 * columns whichever service opened it. $reference is the service's own id of
 * a shipment, an opaque text the caller keeps beside its label, never in
 * shipping_tracking_numbers.
 *
 * Every operation answers an array; pg_label_answer() fills what is missing,
 * drops what it does not know and refuses what cannot be trusted:
 *
 *   success          bool
 *   error            string  a sentence for the operator, '' on success
 *   unclear          bool    a failure that does not say whether the service
 *                            did it (no answer in time, an answer that cannot
 *                            be read): the caller must not open the same
 *                            shipment again as if nothing had happened
 *   reference        string  the service's id of the shipment
 *   tracking_number  string  the carrier's number, 5-40 characters
 *   carrier          string  a pg_shipping_carriers() key, '' when unknown
 *   tracking_url     string  the carrier's own page of the parcel (http/https)
 *   status           string  pg_shipment_statuses(), '' when not given
 *   status_at        int     unix time of that status, 0 when not given
 *   label            string  the label document itself (bytes)
 *   label_format     string  pdf, zpl or svg, '' without a label
 *   barcode          string  the text the label's barcode holds
 *   account          string  test(): the account's name at the service
 *   quotes           array   rate(): list of service (the service's code),
 *                            carrier (a pg_shipping_carriers() key or ''),
 *                            amount (minor units, VAT included, int >= 0),
 *                            currency (ISO 4217); a quote missing any of
 *                            them is dropped
 *   price            array   create(): what the service charged for the
 *                            label, value (a plain decimal as the service
 *                            wrote it, before VAT where the service says
 *                            so) and currency (ISO 4217); empty when the
 *                            service gave none or the label cost nothing
 *                            (a test label)
 *   log              array   sentences for the activity log, in order
 *   raw              array   the service's answer, for the log only
 *
 * track() of a shipment the service knows but the carrier has not scanned
 * yet (no status given, or the service's own "unknown" code) is a success
 * with status created, built by pg_label_track_not_scanned(), never a
 * failure: the tracking job stops a driver after a few failures in a row,
 * which is meant for a service that refuses or cannot be reached, and the
 * parcel row already holds created, so nothing is written. A status code the
 * driver does not know, a refusal and an unreachable service stay failures.
 * A webhook message without a status stays a failure too, so a message cannot
 * move a parcel already on its way back to created.
 *
 * An answer never carries the account's secrets: pg_label_call() masks any
 * secret value it finds in the error, the log and the raw answer, so a
 * service that echoes the request back cannot put a key into a notice or the
 * log.
 *
 * The settings are kept in connect_apps under 'label_<key>', like the payment
 * drivers: secret fields sealed as one map with the site's key and never
 * drawn back, the other fields in options, the card's switch as enabled.
 * A driver added later needs no schema change.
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
 * The operations a driver may define, with the number of arguments each is
 * called with.
 *
 * @return array operation => argument count
 */
function pg_label_operations()
{
    return array(
        'test'   => 1,
        'create' => 2,
        'label'  => 3,
        'cancel' => 2,
        'track'  => 2,
        'pickup' => 2,
        'rate'   => 2,
    );
}

/**
 * The label formats a driver may declare and answer with.
 *
 * @return string[]
 */
function pg_label_formats()
{
    return array('pdf', 'zpl', 'svg');
}

/**
 * Whether a driver key can be one: lowercase, a letter first, single
 * underscores, 2-32 characters (two underscores split key and field in the
 * card's input names).
 *
 * @param mixed $key
 * @return bool
 */
function pg_label_key_valid($key)
{
    return is_string($key)
        && (strlen($key) >= 2)
        && (strlen($key) <= 32)
        && (preg_match('/^[a-z][a-z0-9]*(_[a-z0-9]+)*$/', $key) === 1);
}

/**
 * @param string $key
 * @param string $operation
 * @return string
 */
function pg_label_function_name($key, $operation)
{
    return 'pg_label_' . $key . '_' . $operation;
}


/* ---------------------------------------------------------------------------
   Registry
   --------------------------------------------------------------------------- */

/**
 * The drivers shipped with the release, files under includes/shipping/.
 *
 * @return array key => label, file, portal
 */
function pg_label_builtin_drivers()
{
    return array(
        'geliver'    => array('label' => 'Geliver', 'file' => 'geliver.php', 'portal' => 'https://app.geliver.io/apitokens'),
        'basitkargo' => array('label' => 'Basit Kargo', 'file' => 'basitkargo.php', 'portal' => 'https://basitkargo.com/api'),
        'shippo'     => array('label' => 'Shippo', 'file' => 'shippo.php', 'portal' => 'https://portal.goshippo.com/api-config/api'),
        'sendcloud'  => array('label' => 'Sendcloud', 'file' => 'sendcloud.php', 'portal' => 'https://app.sendcloud.com/v2/settings/integrations/manage'),
        'aras'       => array('label' => 'Aras Kargo', 'file' => 'aras.php', 'portal' => 'https://esasweb.araskargo.com.tr'),
        'kargonomi'  => array('label' => 'Kargonomi', 'file' => 'kargonomi.php', 'portal' => 'https://app.kargonomi.com.tr'),
    );
}

/**
 * A definition checked and filled in, or null when it cannot be used.
 *
 * @param mixed  $key
 * @param mixed  $definition
 * @param string $directory where a relative file name is looked for; '' to
 *                          take absolute paths only (an add-on names its own)
 * @return array|null key, label, file, portal
 */
function pg_label_driver_definition_normalize($key, $definition, $directory)
{
    if (!pg_label_key_valid($key) || !is_array($definition)) {
        return null;
    }

    $text = function ($name) use ($definition) {
        return (isset($definition[$name]) && is_string($definition[$name])) ? trim($definition[$name]) : '';
    };

    $label = $text('label');
    $file = $text('file');
    $portal = $text('portal');

    if (($label === '') || !preg_match('/\.php$/', $file) || preg_match('#(^|[\\\\/])\.\.([\\\\/]|$)#', $file)) {
        return null;
    }

    $absolute = (preg_match('#^(/|[A-Za-z]:[\\\\/]|\\\\\\\\)#', $file) === 1);

    if (!$absolute) {
        if (($directory === '') || (strpbrk($file, '/\\') !== false)) {
            return null;
        }

        $file = rtrim($directory, '/\\') . '/' . $file;
    }

    if (($portal !== '') && (preg_match('#^https://[^\s/]+#i', $portal) !== 1)) {
        $portal = '';
    }

    return array(
        'key'    => $key,
        'label'  => $label,
        'file'   => $file,
        'portal' => $portal,
    );
}

/**
 * The drivers registered during this request (add-ons), key => definition.
 *
 * @return array
 */
function &pg_label_registered_drivers()
{
    static $registered = array();

    return $registered;
}

/**
 * Registers a driver that is not part of the release, its file named with
 * its full path. Refused when the key is taken: a shipped driver is never
 * replaced.
 *
 * @param string $key
 * @param array  $definition as in pg_label_builtin_drivers(), file absolute
 * @return bool
 */
function pg_label_driver_register($key, $definition)
{
    $normalized = pg_label_driver_definition_normalize($key, $definition, '');

    if (($normalized === null) || (pg_label_driver($key) !== null)) {
        return false;
    }

    $registered = &pg_label_registered_drivers();
    $registered[$normalized['key']] = $normalized;

    return true;
}

/**
 * Every driver, the shipped ones first.
 *
 * @return array key => pg_label_driver_definition_normalize()
 */
function pg_label_drivers()
{
    static $builtin = null;

    if ($builtin === null) {
        $builtin = array();

        foreach (pg_label_builtin_drivers() as $key => $definition) {
            $normalized = pg_label_driver_definition_normalize($key, $definition, PG_FUNCTIONS_DIR . '/includes/shipping');

            if ($normalized !== null) {
                $builtin[$key] = $normalized;
            }
        }
    }

    return $builtin + pg_label_registered_drivers();
}

/**
 * @param string $key
 * @return array|null
 */
function pg_label_driver($key)
{
    $drivers = pg_label_drivers();

    return (is_string($key) && isset($drivers[$key])) ? $drivers[$key] : null;
}

/**
 * Loads one driver's functions, once.
 *
 * @param string $key
 * @return bool false for a key no loadable driver answers to
 */
function pg_label_load($key)
{
    static $loaded = array();

    if (is_string($key) && isset($loaded[$key])) {
        return true;
    }

    $definition = pg_label_driver($key);

    if (($definition === null) || !is_file($definition['file'])) {
        return false;
    }

    require_once($definition['file']);

    if (!function_exists(pg_label_function_name($key, 'info'))) {
        return false;
    }

    $loaded[$key] = true;

    return true;
}

/**
 * What a driver's info() declared, checked: only carriers the store knows,
 * only known formats, each once; services only with a code of a quote's
 * shape (pg_label_service_valid()) and a name; rates 'national' for a
 * service whose prices go by the parcel alone, else 'address'; collects
 * true only for a driver that declares it collects cash on delivery (a
 * cash-on-delivery order's remainder, pg_shipment_label_collect()).
 *
 * @param mixed $declared
 * @return array carriers, formats, services (code => name), rates, collects
 */
function pg_label_info_normalize($declared)
{
    $info = array('carriers' => array(), 'formats' => array(), 'services' => array(), 'rates' => 'address', 'collects' => false);

    if (!is_array($declared)) {
        return $info;
    }

    $known = array_keys(pg_shipping_carriers());

    foreach (array('carriers' => $known, 'formats' => pg_label_formats()) as $name => $allowed) {
        if (isset($declared[$name]) && is_array($declared[$name])) {
            $info[$name] = array_values(array_intersect($allowed, array_filter($declared[$name], 'is_string')));
        }
    }

    if (isset($declared['rates']) && ($declared['rates'] === 'national')) {
        $info['rates'] = 'national';
    }

    $info['collects'] = isset($declared['collects']) && ($declared['collects'] === true);

    if (isset($declared['services']) && is_array($declared['services'])) {
        foreach ($declared['services'] as $code => $name) {
            if (pg_label_service_valid($code) && is_string($name) && (trim($name) !== '')) {
                $info['services'][$code] = trim($name);
            }
        }
    }

    return $info;
}

/**
 * The zone a rate() answer holds for, the zip part of its cache row: '' for
 * a driver whose prices go by the parcel alone (info rates 'national'), else
 * the recipient's country and postal code, '<CC>-<ZIP>' (upper-cased, spaces
 * dropped, at most 40 characters). Pure.
 *
 * @param array $info      pg_label_info()
 * @param mixed $recipient the shipment's recipient (country, zip)
 * @return string
 */
function pg_label_rate_zone($info, $recipient)
{
    if (is_array($info) && isset($info['rates']) && ($info['rates'] === 'national')) {
        return '';
    }

    $text = function ($name) use ($recipient) {
        return (is_array($recipient) && isset($recipient[$name]) && is_scalar($recipient[$name])) ? strtoupper(preg_replace('/\s+/', '', (string) $recipient[$name])) : '';
    };

    $country = $text('country');
    $zip = preg_replace('/[^A-Z0-9-]/', '', $text('zip'));

    return substr((($country !== '') ? $country : '--') . '-' . $zip, 0, 40);
}

/**
 * Whether a text can be a service code of a quote: 1-60 printable ASCII
 * characters without spaces, so "label:<driver>:<service>" fits a cache row
 * of 100 characters.
 *
 * @param mixed $service
 * @return bool
 */
function pg_label_service_valid($service)
{
    return is_string($service) && (preg_match('/^[\x21-\x7E]{1,60}$/', $service) === 1);
}

/**
 * The carrier key of a carrier a service names by key or by name, '' for
 * one the store does not know.
 *
 * @param mixed $carrier
 * @return string
 */
function pg_label_carrier_key($carrier)
{
    if (!is_string($carrier) || (trim($carrier) === '')) {
        return '';
    }

    $carrier = trim($carrier);
    $carriers = pg_shipping_carriers();

    return isset($carriers[strtolower($carrier)]) ? strtolower($carrier) : (string) pg_shipping_method_carrier($carrier);
}

/**
 * One quote of a rate() answer checked, or null when it cannot be charged:
 * a service code, a whole amount in minor units of 0 or more, a currency
 * code. The carrier is kept only when the store knows it.
 *
 * @param mixed $quote
 * @return array|null service, carrier, amount, currency
 */
function pg_label_quote_normalize($quote)
{
    if (!is_array($quote) || !isset($quote['service'], $quote['amount'], $quote['currency'])) {
        return null;
    }

    $service = is_string($quote['service']) ? trim($quote['service']) : '';
    $currency = is_string($quote['currency']) ? strtoupper(trim($quote['currency'])) : '';

    if (!pg_label_service_valid($service) || !is_int($quote['amount']) || ($quote['amount'] < 0)
        || (preg_match('/^[A-Z]{3}$/', $currency) !== 1)) {
        return null;
    }

    return array(
        'service'  => $service,
        'carrier'  => pg_label_carrier_key(isset($quote['carrier']) ? $quote['carrier'] : ''),
        'amount'   => $quote['amount'],
        'currency' => $currency,
    );
}

/**
 * The price a service charged for a label, checked: a plain decimal of 0
 * or more as the service wrote it (a point before the decimals, at most
 * six), and a currency code. Anything else is no price, never repaired: the
 * order's shipping cost then stays the rate typed for its method.
 *
 * @param mixed $price array with value (string or int) and currency
 * @return array value (string), currency; empty when there is no price
 */
function pg_label_price_normalize($price)
{
    if (!is_array($price) || !isset($price['value'], $price['currency'])) {
        return array();
    }

    $value = is_int($price['value']) ? (string) $price['value'] : (is_string($price['value']) ? trim($price['value']) : '');
    $currency = is_string($price['currency']) ? strtoupper(trim($price['currency'])) : '';

    if ((preg_match('/^\d{1,12}(\.\d{1,6})?$/', $value) !== 1) || (preg_match('/^[A-Z]{3}$/', $currency) !== 1)) {
        return array();
    }

    return array('value' => $value, 'currency' => $currency);
}

/**
 * A driver's info.
 *
 * @param string $key
 * @return array pg_label_info_normalize()
 */
function pg_label_info($key)
{
    if (!pg_label_load($key)) {
        return pg_label_info_normalize(null);
    }

    try {
        return pg_label_info_normalize(call_user_func(pg_label_function_name($key, 'info')));
    } catch (\Throwable $exception) {
        return pg_label_info_normalize(null);
    }
}

/**
 * Whether a driver defines an operation.
 *
 * @param string $key
 * @param string $operation pg_label_operations() key
 * @return bool
 */
function pg_label_can($key, $operation)
{
    return array_key_exists((string) $operation, pg_label_operations())
        && pg_label_load($key)
        && function_exists(pg_label_function_name($key, (string) $operation));
}


/**
 * The format a label is asked for again with label(): the one it was made
 * in, else the account's Label Format (a driver that offers PDF and ZPL
 * keeps the choice in its label_format field), else the driver's first.
 * Pure.
 *
 * @param array  $info    pg_label_info()
 * @param array  $account pg_label_account()
 * @param string $made    the label row's format, '' when none was kept
 * @return string
 */
function pg_label_fetch_format($info, $account, $made = '')
{
    $formats = (is_array($info) && isset($info['formats']) && is_array($info['formats'])) ? $info['formats'] : array();
    $chosen = (is_array($account) && isset($account['label_format']) && is_string($account['label_format'])) ? $account['label_format'] : '';

    foreach (array((string) $made, $chosen) as $format) {
        if (($format !== '') && in_array($format, $formats, true)) {
            return $format;
        }
    }

    return $formats ? (string) reset($formats) : 'pdf';
}


/**
 * The recipient as one name, for a carrier whose address has no field for
 * the company: the person, then the company, so that a cut keeps the
 * person. Pure.
 *
 * @param mixed $recipient the shipment's recipient (name, company)
 * @param int   $length    the longest name the carrier takes, in characters
 * @return string
 */
function pg_label_recipient_name($recipient, $length)
{
    $parts = array();

    foreach (array('name', 'company') as $name) {
        if (is_array($recipient) && isset($recipient[$name]) && is_scalar($recipient[$name]) && (trim((string) $recipient[$name]) !== '')) {
            $parts[] = trim((string) $recipient[$name]);
        }
    }

    return rtrim(mb_substr(implode(' - ', $parts), 0, $length, 'UTF-8'), ' -');
}

/**
 * The recipient's district (ilçe) for a carrier that asks for one: the
 * district entered at checkout (ship_tos.district), else the city, which
 * held the district before that column existed. Pure.
 *
 * @param array $recipient the shipment's recipient
 * @return string
 */
function pg_label_recipient_district($recipient)
{
    foreach (array('district', 'city') as $name) {
        if (is_array($recipient) && isset($recipient[$name]) && is_scalar($recipient[$name]) && (trim((string) $recipient[$name]) !== '')) {
            return trim((string) $recipient[$name]);
        }
    }

    return '';
}


/* ---------------------------------------------------------------------------
   Answers
   --------------------------------------------------------------------------- */

/**
 * A failed answer.
 *
 * @param string $error
 * @param array  $raw
 * @param bool   $unclear
 * @return array
 */
function pg_label_failure($error, $raw = array(), $unclear = false)
{
    return pg_label_answer('', array(
        'success' => false,
        'unclear' => (bool) $unclear,
        'error'   => (string) $error,
        'raw'     => is_array($raw) ? $raw : array(),
    ));
}

/**
 * Whether a label document is of the format it is said to be: a PDF starts
 * with its header, a ZPL label holds a format start command, an SVG is one
 * pg_label_svg_valid() accepts.
 *
 * @param string $label
 * @param string $format
 * @return bool
 */
function pg_label_document_valid($label, $format)
{
    if (!is_string($label) || ($label === '')) {
        return false;
    }

    if ($format === 'pdf') {
        return strncmp($label, '%PDF-', 5) === 0;
    }

    if ($format === 'svg') {
        return pg_label_svg_valid($label);
    }

    return ($format === 'zpl') && (stripos($label, '^XA') !== false);
}

/**
 * Whether an SVG label can be kept and shown: an <svg> root after at most
 * an XML declaration and comments, and nothing that reaches outside the
 * document. A label is shapes and text; a reference to another address
 * (href, src, url(), @import), a document type (entities), script, event
 * attributes or embedded HTML are refused, so the file stays inert wherever
 * it is opened. An embedded PNG, JPEG or GIF (a logo) is allowed. Pure.
 *
 * @param string $svg
 * @return bool
 */
function pg_label_svg_valid($svg)
{
    if (!is_string($svg) || ($svg === '') || (strlen($svg) > 5242880)) {
        return false;
    }

    if (strncmp($svg, "\xEF\xBB\xBF", 3) === 0) {
        $svg = substr($svg, 3);
    }

    if ((preg_match('/^(?:\s*(?:<\?xml\s[^>]*\?>|<!--.*?-->))*\s*<svg[\s>]/si', $svg) !== 1)
        || (stripos($svg, '</svg>') === false)) {
        return false;
    }

    if (preg_match('/<!(?:DOCTYPE|ENTITY)|<\?xml-stylesheet|<(?:[\w-]+:)?(?:script|foreignObject|iframe|object|embed)[\s>\/]|@import|[\s"\'\/]on[a-z]+\s*=/i', $svg) === 1) {
        return false;
    }

    // Every address an attribute or a style names must point into the
    // document itself or be an embedded raster image.
    preg_match_all('/(?:^|[\s"\'])(?:[\w-]+:)?(?:href|src)\s*=\s*(["\'])(.*?)\1/si', $svg, $attributes);
    preg_match_all('/url\(\s*(["\']?)(.*?)\1\s*\)/si', $svg, $urls);

    foreach (array_merge($attributes[2], $urls[2]) as $address) {
        $address = trim(html_entity_decode($address, ENT_QUOTES | ENT_XML1, 'UTF-8'));

        if (($address !== '') && ($address[0] !== '#') && (preg_match('/^data:image\/(?:png|jpeg|gif);base64,/i', $address) !== 1)) {
            return false;
        }
    }

    return true;
}

/**
 * The track() answer of a shipment the service knows but the carrier has not
 * scanned yet: a success with status created and no time, so the tracking
 * job writes nothing on a parcel that holds created and counts no failure
 * (see the header of this file). Pure.
 *
 * @param string $reference the service's id of the shipment
 * @return array
 */
function pg_label_track_not_scanned($reference)
{
    return array(
        'success'   => true,
        'reference' => is_scalar($reference) ? (string) $reference : '',
        'status'    => 'created',
        'status_at' => 0,
    );
}

/**
 * A driver's answer in the fixed shape (see the header of this file). Keys
 * the shape does not have are dropped, so nothing a service adds of its own
 * reaches a caller.
 *
 * A success the caller cannot act on becomes an unclear failure: create()
 * without the service's reference or a tracking number of a parcel's shape,
 * label() without a document of a known format, track() without a known
 * status. The service may have done it; the operator looks on its screen.
 *
 * @param string $operation pg_label_operations() key, '' for none
 * @param mixed  $answer    what the driver returned
 * @return array
 */
function pg_label_answer($operation, $answer)
{
    $shape = array(
        'success'         => false,
        'error'           => '',
        'unclear'         => false,
        'reference'       => '',
        'tracking_number' => '',
        'carrier'         => '',
        'tracking_url'    => '',
        'status'          => '',
        'status_at'       => 0,
        'label'           => '',
        'label_format'    => '',
        'barcode'         => '',
        'account'         => '',
        'quotes'          => array(),
        'price'           => array(),
        'collect'         => 0,
        'log'             => array(),
        'raw'             => array(),
    );

    if (!is_array($answer)) {
        $shape['error'] = lang('The carrier label service gave no answer.');

        return $shape;
    }

    foreach (array('error', 'reference', 'tracking_number', 'status', 'barcode', 'account', 'label_format') as $text) {
        if (isset($answer[$text]) && is_scalar($answer[$text])) {
            $shape[$text] = trim((string) $answer[$text]);
        }
    }

    // The document is bytes: nothing is trimmed off it.
    if (isset($answer['label']) && is_string($answer['label'])) {
        $shape['label'] = $answer['label'];
    }

    if (isset($answer['raw']) && is_array($answer['raw'])) {
        $shape['raw'] = $answer['raw'];
    }

    if (isset($answer['log']) && is_array($answer['log'])) {
        $shape['log'] = array_values(array_map('strval', array_filter($answer['log'], 'is_scalar')));
    }

    // What the carrier collects from the recipient on delivery, in minor
    // units of the shipment's currency; 0 for none.
    if (isset($answer['collect']) && is_numeric($answer['collect'])) {
        $shape['collect'] = max(0, (int) round((float) $answer['collect']));
    }

    if (isset($answer['status_at']) && is_int($answer['status_at']) && ($answer['status_at'] > 0)) {
        $shape['status_at'] = $answer['status_at'];
    }

    // A carrier the store knows by key or by name; any other stays unknown,
    // and the shipment row then reads it from the shipping method.
    if (isset($answer['carrier'])) {
        $shape['carrier'] = pg_label_carrier_key($answer['carrier']);
    }

    // A quote that cannot be charged as it is is dropped, never repaired.
    if (isset($answer['quotes']) && is_array($answer['quotes'])) {
        foreach ($answer['quotes'] as $quote) {
            $quote = pg_label_quote_normalize($quote);

            if ($quote !== null) {
                $shape['quotes'][] = $quote;
            }
        }
    }

    if (isset($answer['tracking_url'])) {
        $shape['tracking_url'] = pg_shipment_tracking_url_clean($answer['tracking_url']);
    }

    // What the service charged for the label, as it wrote it: the Accounting
    // module turns it into minor units of the order's currency.
    if (isset($answer['price'])) {
        $shape['price'] = pg_label_price_normalize($answer['price']);
    }

    if (!in_array($shape['status'], pg_shipment_statuses(), true)) {
        $shape['status'] = '';
        $shape['status_at'] = 0;
    }

    if (($shape['tracking_number'] !== '') && (preg_match('/^[A-Za-z0-9][A-Za-z0-9 -]{4,39}$/', $shape['tracking_number']) !== 1)) {
        $shape['tracking_number'] = '';
    }

    if ((strlen($shape['reference']) > 100) || (preg_match('/[\x00-\x1F\x7F]/', $shape['reference']) === 1)) {
        $shape['reference'] = '';
    }

    if (!in_array($shape['label_format'], pg_label_formats(), true) || !pg_label_document_valid($shape['label'], $shape['label_format'])) {
        $shape['label'] = '';
        $shape['label_format'] = '';
    }

    $shape['success'] = (isset($answer['success']) && ($answer['success'] === true));

    if (!$shape['success']) {
        $shape['unclear'] = (isset($answer['unclear']) && ($answer['unclear'] === true));

        if ($shape['error'] === '') {
            $shape['error'] = lang('The carrier label service refused the request.');
        }

        return $shape;
    }

    $shape['error'] = '';

    // No price is a plain failure: asking changes nothing at the service.
    if (($operation === 'rate') && ($shape['quotes'] === array())) {
        $shape['success'] = false;
        $shape['error'] = lang('The carrier label service gave no price for this parcel.');

        return $shape;
    }

    $unreadable = (($operation === 'create') && (($shape['reference'] === '') || ($shape['tracking_number'] === '')))
        || (($operation === 'label') && ($shape['label'] === ''))
        || (($operation === 'track') && ($shape['status'] === ''));

    if ($unreadable) {
        $shape['success'] = false;
        $shape['unclear'] = true;
        $shape['error'] = lang('The carrier label service gave an answer that cannot be read. Check the shipment on the service\'s own screen before trying again.');
    }

    return $shape;
}

/**
 * Text with every secret value of an account replaced by asterisks.
 *
 * @param mixed $value  a string, or an array of them (walked)
 * @param array $secrets the secret values, each at least four characters
 * @return mixed
 */
function pg_label_mask($value, $secrets)
{
    if (is_array($value)) {
        foreach ($value as $name => $item) {
            $value[$name] = pg_label_mask($item, $secrets);
        }

        return $value;
    }

    return is_string($value) ? str_replace($secrets, '****', $value) : $value;
}

/**
 * Calls one operation of a driver.
 *
 * @param string $key
 * @param string $operation pg_label_operations() key
 * @param array  $args      the operation's arguments, the account last
 * @return array pg_label_answer()
 */
function pg_label_call($key, $operation, $args = array())
{
    $operations = pg_label_operations();
    $operation = (string) $operation;

    if (!isset($operations[$operation]) || !pg_label_load($key)) {
        return pg_label_failure(lang('This carrier label service is not available.'));
    }

    $function = pg_label_function_name($key, $operation);

    if (!function_exists($function)) {
        return pg_label_failure(lang('This carrier label service cannot do that.'));
    }

    $args = is_array($args) ? array_values($args) : array();
    $args = array_pad(array_slice($args, 0, $operations[$operation]), $operations[$operation], null);

    // The secrets of the account handed in: masked in whatever comes back.
    $secrets = array();
    $account = $args ? $args[count($args) - 1] : null;

    foreach (pg_label_fields($key) as $field) {
        if (($field['type'] === 'secret') && is_array($account) && isset($account[$field['name']])
            && is_string($account[$field['name']]) && (strlen($account[$field['name']]) >= 4)) {
            $secrets[] = $account[$field['name']];
        }
    }

    try {
        $answer = pg_label_answer($operation, call_user_func_array($function, $args));
    } catch (\Throwable $exception) {
        // An \Error stops the driver before anything is sent; an exception
        // from its network layer does not say whether the request went out.
        $answer = pg_label_failure(
            lang('The carrier label service could not be reached.'),
            array('exception' => get_class($exception), 'message' => $exception->getMessage()),
            !($exception instanceof \Error));
    }

    if ($secrets) {
        foreach (array('error', 'log', 'raw') as $name) {
            $answer[$name] = pg_label_mask($answer[$name], $secrets);
        }
    }

    return $answer;
}

/**
 * The options pg_shipment_record() takes for a parcel a label service opened.
 * Only the columns every parcel row has: the service's reference, label and
 * barcode stay with the label, so the row reads the same whichever service
 * wrote it.
 *
 * @param array $answer pg_label_answer() of create()
 * @return array source, and carrier and tracking_url when the service gave them
 */
function pg_label_shipment_options($answer)
{
    $options = array('source' => 'carrier');

    if (!empty($answer['carrier'])) {
        $options['carrier'] = (string) $answer['carrier'];
    }

    if (!empty($answer['tracking_url'])) {
        $options['tracking_url'] = (string) $answer['tracking_url'];
    }

    return $options;
}


/* ---------------------------------------------------------------------------
   Settings
   --------------------------------------------------------------------------- */

/**
 * The connect_apps key a driver's settings are kept under.
 *
 * @param string $key
 * @return string
 */
function pg_label_settings_key($key)
{
    return 'label_' . $key;
}

/**
 * The name a driver's input is posted under.
 *
 * @param string $key
 * @param string $field a field name, or 'present' / 'enabled' / 'row' / 'auto_label'
 * @return string
 */
function pg_label_input_name($key, $field)
{
    return 'label_' . $key . '__' . $field;
}

/**
 * A driver's account fields: the shape the payment drivers declare
 * (pg_payment_fields_normalize()), switches left out. Each field also says
 * whether it is one of the account's keys ('connection'): every secret, and
 * a text field the driver declares with 'connection' => true (a user name,
 * a customer code). The keys are typed on the driver's page of Connections;
 * the other fields stay on the Shipping card.
 *
 * @param string $key
 * @return array
 */
function pg_label_fields($key)
{
    $function = pg_label_function_name((string) $key, 'fields');

    if (!pg_label_load($key) || !function_exists($function)) {
        return array();
    }

    try {
        $declared = call_user_func($function);
        $fields = pg_payment_fields_normalize($declared);
    } catch (\Throwable $exception) {
        return array();
    }

    $connection = array();

    foreach ((array) $declared as $field) {
        if (is_array($field) && isset($field['name']) && is_string($field['name']) && isset($field['connection']) && ($field['connection'] === true)) {
            $connection[$field['name']] = true;
        }
    }

    $kept = array();

    foreach ($fields as $field) {
        if ($field['type'] !== 'switch') {
            $field['connection'] = ($field['type'] === 'secret') || (($field['type'] === 'text') && isset($connection[$field['name']]));
            $kept[] = $field;
        }
    }

    return $kept;
}

/**
 * The part of a driver's fields one side writes: 'keys' (the driver's page
 * of Connections) or 'card' (the Shipping card). Pure.
 *
 * @param array  $fields pg_label_fields()
 * @param string $part   'keys' or 'card'
 * @return array
 */
function pg_label_fields_part($fields, $part)
{
    $part_fields = array();

    foreach ($fields as $field) {
        if (!empty($field['connection']) === ($part === 'keys')) {
            $part_fields[] = $field;
        }
    }

    return $part_fields;
}

/**
 * Whether every required key of a driver is stored and readable with this
 * site's key. Pure.
 *
 * @param array $fields   pg_label_fields()
 * @param array $settings pg_label_settings()
 * @return bool
 */
function pg_label_keys_complete($fields, $settings)
{
    if (isset($settings['readable']) && !$settings['readable']) {
        return false;
    }

    foreach (pg_label_fields_part($fields, 'keys') as $field) {
        if (!$field['required']) {
            continue;
        }

        $stored = ($field['type'] === 'secret')
            ? isset($settings['secrets'][$field['name']])
            : (isset($settings['values'][$field['name']]) && (trim((string) $settings['values'][$field['name']]) !== ''));

        if (!$stored) {
            return false;
        }
    }

    return true;
}

/**
 * Whether any key of a driver is stored (Disconnect is offered). Pure.
 *
 * @param array $fields   pg_label_fields()
 * @param array $settings pg_label_settings()
 * @return bool
 */
function pg_label_keys_stored($fields, $settings)
{
    foreach (pg_label_fields_part($fields, 'keys') as $field) {
        if ($field['type'] === 'secret') {
            if (isset($settings['secrets'][$field['name']])) {
                return true;
            }
        } elseif (isset($settings['values'][$field['name']]) && (trim((string) $settings['values'][$field['name']]) !== '')) {
            return true;
        }
    }

    // Secrets this site's key cannot read are still stored.
    return !empty($settings['secret_stored']) && isset($settings['readable']) && !$settings['readable'];
}

/**
 * The post a driver's page of Connections gives pg_label_settings_decide():
 * its keys as typed, the marker, the switch and the automatic label as
 * stored (only the card changes them), and the connection test when Save
 * and try was pressed. Pure.
 *
 * @param string $key
 * @param array  $fields   pg_label_fields()
 * @param array  $post     the page's form
 * @param array  $settings pg_label_settings()
 * @return array
 */
function pg_label_page_post($key, $fields, $post, $settings)
{
    $page_post = array(pg_label_input_name($key, 'present') => '1');

    foreach (pg_label_fields_part($fields, 'keys') as $field) {
        $input = pg_label_input_name($key, $field['name']);
        $page_post[$input] = (isset($post[$input]) && is_string($post[$input])) ? $post[$input] : '';
    }

    if (!empty($settings['enabled'])) {
        $page_post[pg_label_input_name($key, 'enabled')] = '1';
    }

    if (isset($settings['values']['auto_label']) && ((string) $settings['values']['auto_label'] === '1')) {
        $page_post[pg_label_input_name($key, 'auto_label')] = '1';
    }

    if (!empty($post['submit_try'])) {
        $page_post['label_test'] = $key;
    }

    return $page_post;
}

/**
 * The mark on the Shipping card when a driver is newly switched on while
 * its keys are missing on its page of Connections. A driver already on is
 * never refused, so a running store keeps saving. Pure.
 *
 * @param string $label    the driver's name
 * @param array  $fields   pg_label_fields()
 * @param array  $settings pg_label_settings()
 * @param bool   $enabled  the post switches it on
 * @return string '' or the message
 */
function pg_label_choice_refusal($label, $fields, $settings, $enabled)
{
    if (!$enabled || !empty($settings['enabled']) || pg_label_keys_complete($fields, $settings)) {
        return '';
    }

    return lang(array('string' => 'Set up the {var:1} keys on its page of Connections first.', 'vars' => array(h($label))));
}

/**
 * A driver's connection on the Shipping card: Connected or Not connected and
 * the way to its page of Connections. Pure.
 *
 * @param string $key
 * @param array  $definition pg_label_driver()
 * @param array  $fields     pg_label_fields()
 * @param array  $settings   pg_label_settings()
 * @return string HTML
 */
function pg_label_connection_html($key, $definition, $fields, $settings)
{
    $connected = pg_label_keys_complete($fields, $settings);

    return pg_payment_connection_block_html(pg_label_input_name($key, 'connection'), $definition['label'], $connected, $connected
        ? lang('The keys are kept on its page of Connections.')
        : lang('The keys are missing, so no label can be made with this service. Enter them on its page of Connections.'),
        pg_payment_gateway_connections_url($key, 'pgset-shipping'));
}

/**
 * Removes a driver's keys (Disconnect on its page of Connections): its key
 * fields are emptied and its key secrets dropped; the switch, the card's
 * choices and the status webhook's own values stay.
 *
 * @param string $key
 * @param int    $user_id
 * @return bool false when nothing is kept for it here
 */
function pg_label_forget_keys($key, $user_id)
{
    if (!pg_connect_schema_ready() || (pg_label_driver($key) === null)) {
        return false;
    }

    $provider = pg_label_settings_key($key);
    $existing = db_item("SELECT secret, options FROM connect_apps WHERE provider = '" . e($provider) . "'");

    if (!is_array($existing)) {
        return false;
    }

    $options = json_decode((string) $existing['options'], true);
    $options = is_array($options) ? array_filter($options, 'is_scalar') : array();
    $secrets = pg_connect_unseal($existing['secret']);

    foreach (pg_label_fields_part(pg_label_fields($key), 'keys') as $field) {
        unset($options[$field['name']], $secrets[$field['name']]);
    }

    $sealed = ($secrets && pg_connect_can_seal()) ? pg_connect_seal($secrets) : '';

    db("UPDATE connect_apps SET
        secret = '" . e($sealed) . "',
        options = '" . e(json_encode((object) $options)) . "',
        updated_user_id = '" . (int) $user_id . "',
        updated_timestamp = UNIX_TIMESTAMP()
        WHERE provider = '" . e($provider) . "'");

    return true;
}

/**
 * A driver's stored settings.
 *
 * @param string $key
 * @return array values (field => text), secrets (field => text; only what
 *               this site's key can read), secret_stored, readable, enabled,
 *               exists
 */
function pg_label_settings($key)
{
    $row = pg_connect_schema_ready()
        ? db_item("SELECT secret, options, enabled FROM connect_apps WHERE provider = '" . e(pg_label_settings_key($key)) . "'")
        : null;

    $settings = array(
        'values'        => array(),
        'secrets'       => array(),
        'secret_stored' => false,
        'readable'      => true,
        'enabled'       => false,
        'exists'        => is_array($row),
    );

    if (is_array($row)) {
        $options = json_decode((string) $row['options'], true);
        $secrets = pg_connect_unseal($row['secret']);

        $settings['values'] = is_array($options) ? array_map('strval', array_filter($options, 'is_scalar')) : array();
        $settings['secrets'] = array_map('strval', array_filter($secrets, 'is_scalar'));
        $settings['secret_stored'] = ((string) $row['secret'] !== '');
        $settings['readable'] = !$settings['secret_stored'] || ($settings['secrets'] !== array());
        $settings['enabled'] = ((int) $row['enabled'] === 1);
    }

    return $settings;
}

/**
 * The account a driver's operations are called with: every field's stored
 * value (secrets unsealed), its default when none is stored.
 *
 * @param array $fields   pg_label_fields()
 * @param array $settings pg_label_settings()
 * @return array field => text
 */
function pg_label_account($fields, $settings)
{
    $account = array();

    foreach ($fields as $field) {
        $name = $field['name'];

        if ($field['type'] === 'secret') {
            $account[$name] = isset($settings['secrets'][$name]) ? $settings['secrets'][$name] : '';
        } else {
            $account[$name] = isset($settings['values'][$name]) ? $settings['values'][$name] : $field['default'];
        }
    }

    return $account;
}

/**
 * Whether a driver is switched on with every required field stored and
 * readable: it may open shipments.
 *
 * @param string $key
 * @return bool
 */
function pg_label_ready($key)
{
    if (pg_label_driver($key) === null) {
        return false;
    }

    $settings = pg_label_settings($key);

    if (!$settings['enabled'] || !$settings['readable']) {
        return false;
    }

    $fields = pg_label_fields($key);
    $account = pg_label_account($fields, $settings);

    foreach ($fields as $field) {
        if ($field['required'] && ($account[$field['name']] === '')) {
            return false;
        }
    }

    return true;
}

/**
 * What a post of the Shipping card asks for one driver, decided from the
 * post and the stored settings alone: no database, no service.
 *
 * Only a driver whose fields were on the posted form is decided. An empty
 * secret keeps the stored one; a value outside a select's options keeps the
 * stored one (or the default); a required field is required only while the
 * driver is switched on. Only a change is written, and a driver never set
 * up gets no row while it is off with every value at its default. A stored
 * value of a field not given is kept: the card decides its part of the
 * fields, the driver's page of Connections its keys (pg_label_fields_part()).
 *
 * A driver that can create keeps its automatic label switch in the values
 * beside its fields: auto_label '1' and auto_label_since, the time it was
 * turned on (kept while it stays on with the driver), so no order paid
 * before then gets a label (includes/fn/shipment_label_auto.php). While it
 * is off neither value is kept.
 *
 * @param string $key
 * @param array  $fields pg_label_fields()
 * @param array  $post
 * @param array  $stored pg_label_settings()
 * @param int    $now    0 for time()
 * @return array posted, key, values, secrets (only the newly typed ones),
 *               enabled, changed, test (its connection test was asked for),
 *               marks (input name => sentence)
 */
function pg_label_settings_decide($key, $fields, $post, $stored, $now = 0)
{
    if (!is_array($post) || !isset($post[pg_label_input_name($key, 'present')])) {
        return array('posted' => false);
    }

    $posted = function ($name) use ($post, $key) {
        $input = pg_label_input_name($key, $name);

        return (isset($post[$input]) && is_string($post[$input])) ? $post[$input] : '';
    };

    $enabled = ($posted('enabled') === '1');
    $values = array();
    $secrets = array();
    $marks = array();

    foreach ($fields as $field) {
        $name = $field['name'];
        $input = pg_label_input_name($key, $name);
        $raw = $posted($name);
        $label = h($field['label']);

        if ($field['type'] === 'secret') {
            $typed = trim($raw);

            if ($typed !== '') {
                if (mb_strlen($typed) > $field['max_length']) {
                    $marks[$input] = lang(array('string' => '{var:1} is too long.', 'vars' => array($label)));
                }

                if (!isset($stored['secrets'][$name]) || ($stored['secrets'][$name] !== $typed)) {
                    $secrets[$name] = $typed;
                }
            } elseif ($field['required'] && $enabled && !isset($stored['secrets'][$name])) {
                $marks[$input] = lang(array('string' => '{var:1} is required.', 'vars' => array($label)));
            }
        } elseif ($field['type'] === 'select') {
            if (array_key_exists($raw, $field['options'])) {
                $values[$name] = $raw;
            } elseif (isset($stored['values'][$name]) && array_key_exists($stored['values'][$name], $field['options'])) {
                $values[$name] = $stored['values'][$name];
            } else {
                $values[$name] = $field['default'];
            }
        } else {
            $value = trim($raw);

            if (mb_strlen($value) > $field['max_length']) {
                $marks[$input] = lang(array('string' => '{var:1} is too long.', 'vars' => array($label)));
            } elseif ($field['required'] && $enabled && ($value === '')) {
                $marks[$input] = lang(array('string' => '{var:1} is required.', 'vars' => array($label)));
            }

            $values[$name] = $value;
        }
    }

    // The customs block's codes are read with the product screen's rules
    // (pg_label_customs_fields()).
    foreach (pg_label_customs_settings_problems($values) as $name => $sentence) {
        $marks[pg_label_input_name($key, $name)] = $sentence;
    }

    $stored_values = (isset($stored['values']) && is_array($stored['values'])) ? $stored['values'] : array();
    $auto_was_on = isset($stored_values['auto_label']) && ((string) $stored_values['auto_label'] === '1');
    $auto_turned_off = false;

    if (pg_label_can($key, 'create')) {
        if ($enabled && ($posted('auto_label') === '1')) {
            $since = ($auto_was_on && !empty($stored['enabled'])) ? (int) (isset($stored_values['auto_label_since']) ? $stored_values['auto_label_since'] : 0) : 0;

            $values['auto_label'] = '1';
            $values['auto_label_since'] = (string) (($since > 0) ? $since : (((int) $now > 0) ? (int) $now : time()));
        } else {
            $auto_turned_off = $auto_was_on;
        }
    }

    // The card and the driver's page of Connections each decide their own
    // fields: the stored values of the others are kept as they are.
    $own = array('auto_label' => true, 'auto_label_since' => true);

    foreach ($fields as $field) {
        $own[$field['name']] = true;
    }

    $values = array_merge(array_diff_key($stored_values, $own), $values);

    if (!empty($stored['exists'])) {
        $compare = $stored_values;
        $changed = ($enabled !== !empty($stored['enabled'])) || $auto_turned_off;
    } else {
        $compare = array();

        foreach ($fields as $field) {
            $compare[$field['name']] = $field['default'];
        }

        $changed = $enabled;
    }

    foreach ($values as $name => $value) {
        if (!isset($compare[$name]) || ($compare[$name] !== $value)) {
            $changed = true;
        }
    }

    if ($secrets !== array()) {
        $changed = true;
    }

    return array(
        'posted'  => true,
        'key'     => $key,
        'values'  => $values,
        'secrets' => $secrets,
        'enabled' => $enabled,
        'changed' => $changed,
        'test'    => (isset($post['label_test']) && ($post['label_test'] === $key)),
        'marks'   => $marks,
    );
}

/**
 * Checks the label drivers' fields of a post of the Shipping card and marks
 * what is refused, before anything on the card is written.
 *
 * @param array    $post     $_POST
 * @param liveform $liveform
 * @return array key => pg_label_settings_decide(), for pg_label_settings_save()
 */
function pg_label_settings_check($post, $liveform)
{
    $decisions = array();

    foreach (pg_label_drivers() as $key => $definition) {
        $fields = pg_label_fields($key);
        $settings = pg_label_settings($key);

        // The card writes the switch and its choices; the keys are typed on
        // the driver's page of Connections.
        $decision = pg_label_settings_decide($key, pg_label_fields_part($fields, 'card'), $post, $settings);

        if (!$decision['posted']) {
            continue;
        }

        foreach ($decision['marks'] as $input => $sentence) {
            $liveform->mark_error($input, $sentence);
        }

        $refusal = pg_label_choice_refusal($definition['label'], $fields, $settings, $decision['enabled']);

        if ($refusal !== '') {
            $liveform->mark_error(pg_label_input_name($key, 'enabled'), $refusal);
        }

        if ($decision['changed'] && !pg_connect_schema_ready()) {
            $liveform->mark_error(pg_label_input_name($key, 'enabled'), lang('The database has not been upgraded yet. Run the software update first.'));
        } elseif (($decision['secrets'] !== array()) && !pg_connect_can_seal()) {
            $liveform->mark_error(pg_label_input_name($key, (string) key($decision['secrets'])), lang('This site has no encryption key, so it cannot keep the keys of a carrier label service.'));
        }

        $decisions[$key] = $decision;
    }

    return $decisions;
}

/**
 * Stores a driver's settings. The secrets given are added to the stored
 * ones; a stored secret is never cleared here.
 *
 * @param string $key
 * @param array  $values  field => text
 * @param array  $secrets field => text, only the newly typed ones
 * @param bool   $enabled
 * @param int    $user_id
 * @return bool false when they cannot be kept here
 */
function pg_label_settings_store($key, $values, $secrets, $enabled, $user_id)
{
    if (!pg_connect_schema_ready() || (pg_label_driver($key) === null) || ($secrets && !pg_connect_can_seal())) {
        return false;
    }

    $provider = pg_label_settings_key($key);
    $existing = db_item("SELECT secret FROM connect_apps WHERE provider = '" . e($provider) . "'");
    $sealed = is_array($existing) ? (string) $existing['secret'] : '';

    if ($secrets) {
        $sealed = pg_connect_seal(array_merge(pg_connect_unseal($sealed), $secrets));
    }

    $columns = "client_id = '',
        secret = '" . e($sealed) . "',
        options = '" . e(json_encode((object) $values)) . "',
        enabled = '" . ($enabled ? 1 : 0) . "',
        updated_user_id = '" . (int) $user_id . "',
        updated_timestamp = UNIX_TIMESTAMP()";

    if (is_array($existing)) {
        db("UPDATE connect_apps SET " . $columns . " WHERE provider = '" . e($provider) . "'");
    } else {
        db("INSERT INTO connect_apps SET provider = '" . e($provider) . "', " . $columns);
    }

    return true;
}

/**
 * Writes what pg_label_settings_check() decided, then runs the connection
 * test that was asked for, with the settings as now stored, and registers or
 * removes the service's status webhook (includes/fn/carrier_webhook.php).
 * A service
 * switched on that can say where its parcels are puts the hourly shipment
 * tracking job in the general job's list (includes/fn/shipment_tracking.php).
 *
 * @param array    $decisions pg_label_settings_check()
 * @param int      $user_id
 * @param liveform $liveform
 */
function pg_label_settings_save($decisions, $user_id, $liveform)
{
    $tracking = false;

    foreach ($decisions as $key => $decision) {
        if (empty($decision['posted'])) {
            continue;
        }

        // A service switched on by this save brings the job; one that was on
        // already leaves it as its own switch has it.
        $tracking = $tracking || ($decision['enabled'] && empty(pg_label_settings($key)['enabled']) && pg_label_can($key, 'track'));

        if ($decision['changed']) {
            pg_label_settings_store($key, $decision['values'], $decision['secrets'], $decision['enabled'], $user_id);
        }

        if ($decision['test']) {
            pg_label_settings_test($key, $liveform);
        }

        // The service's status webhook, for a driver that has one.
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/carrier_webhook.php');
        pg_carrier_webhook_sync($key, $decision, $liveform);
    }

    if ($tracking) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/shipment_tracking.php');
        pg_shipment_tracking_job_switch_on();
    }
}

/**
 * The settings' connection test of one driver.
 *
 * @param string   $key
 * @param liveform $liveform
 */
function pg_label_settings_test($key, $liveform)
{
    $definition = pg_label_driver($key);

    if ($definition === null) {
        return;
    }

    $fields = pg_label_fields($key);
    $answer = pg_label_call($key, 'test', array(pg_label_account($fields, pg_label_settings($key))));

    if ($answer['success']) {
        $liveform->add_notice(lang(array('string' => '{var:1} accepted the credentials.', 'vars' => array(h($definition['label'])))));
    } else {
        $liveform->add_notice(lang(array('string' => '{var:1} refused the connection: {var:2}', 'vars' => array(h($definition['label']), h($answer['error'])))));
    }
}

/**
 * The label drivers' rows of the Shipping card: the group "Carrier labels",
 * then per driver a pg-switch heading its connection (the keys are typed on
 * its page of Connections), the fields that are no keys and a connection
 * test, all drawn whatever the switch says. Nothing when no driver is
 * installed.
 *
 * @return string
 */
function pg_label_settings_rows()
{
    $drivers = pg_label_drivers();

    if (!$drivers) {
        return '';
    }

    $html = '
                    <div class="col-12">
                        <h3 class="pg-group-label mb-0">' . lang('Carrier labels') . '</h3>
                        <p class="pg-field-help pg-text-meta fg-secondary mb-0">' . lang('Shipments, labels and tracking numbers created through the account of a shipping service.') . '</p>
                    </div>';

    foreach ($drivers as $key => $definition) {
        $fields = pg_label_fields($key);
        $settings = pg_label_settings($key);
        $enabled_id = pg_label_input_name($key, 'enabled');
        $info = pg_label_info($key);

        $carriers = array();

        foreach ($info['carriers'] as $carrier) {
            $carriers[] = pg_shipping_carriers()[$carrier]['name'];
        }

        // The service's switch heads its fields, drawn whatever it says.
        $html .= '
                    <div class="col-12" id="' . h($enabled_id) . '_cell">
                        <input type="hidden" name="' . h(pg_label_input_name($key, 'present')) . '" value="1"/>
                        <div class="d-flex align-items-center gap-5">
                            <input type="checkbox" class="pg-switch" value="1"' . ($settings['enabled'] ? ' checked="checked"' : '') . ' id="' . h($enabled_id) . '" name="' . h($enabled_id) . '" data-pg-feedback-in="' . h($enabled_id) . '_cell"' . ($carriers ? ' aria-describedby="' . h($enabled_id) . '_help"' : '') . '/>
                            <label class="pg-group-label mb-0" for="' . h($enabled_id) . '">' . h($definition['label']) . '</label>
                        </div>' . ($carriers ? '
                        <p class="pg-field-help pg-text-meta fg-secondary mb-0" id="' . h($enabled_id) . '_help">' . h(implode(', ', $carriers)) . '</p>' : '') . '
                    </div>'
            // The keys are typed on the driver's page of Connections.
            . pg_label_connection_html($key, $definition, $fields, $settings);

        foreach (pg_label_fields_part($fields, 'card') as $field) {
            $id = pg_label_input_name($key, $field['name']);
            $value = isset($settings['values'][$field['name']]) ? $settings['values'][$field['name']] : $field['default'];
            $described = ($field['help'] !== '') ? ' aria-describedby="' . h($id) . '_help"' : '';
            $help = ($field['help'] !== '') ? '
                        <div class="form-text" id="' . h($id) . '_help">' . h($field['help']) . '</div>' : '';

            if ($field['type'] === 'select') {
                $options = '';

                foreach ($field['options'] as $option => $option_label) {
                    $options .= '<option value="' . h($option) . '"' . (((string) $option === $value) ? ' selected="selected"' : '') . '>' . h($option_label) . '</option>';
                }

                $input = '<select class="form-control" id="' . h($id) . '" name="' . h($id) . '"' . $described . '>' . $options . '</select>';
            } else {
                $input = '<input class="form-control" type="text" id="' . h($id) . '" name="' . h($id) . '" value="' . h($value) . '" maxlength="' . (int) $field['max_length'] . '" autocomplete="off"' . $described . '/>';
            }

            $html .= '
                    <div class="pg-f-md">
                        <label class="form-label" for="' . h($id) . '">' . h($field['label']) . '</label>
                        ' . $input . $help . '
                    </div>';
        }

        // The automatic label once an order is paid
        // (includes/fn/shipment_label_auto.php).
        if (pg_label_can($key, 'create')) {
            $auto_id = pg_label_input_name($key, 'auto_label');
            $auto_on = isset($settings['values']['auto_label']) && ($settings['values']['auto_label'] === '1');

            $html .= '
                    <div class="col-12">
                        <div class="d-flex align-items-center gap-5">
                            <input type="checkbox" class="pg-switch" value="1"' . ($auto_on ? ' checked="checked"' : '') . ' id="' . h($auto_id) . '" name="' . h($auto_id) . '" aria-describedby="' . h($auto_id) . '_help"/>
                            <label class="pg-text-2" for="' . h($auto_id) . '">' . lang('Create the label automatically once the order is paid') . '</label>
                        </div>
                        <p class="pg-field-help pg-text-meta fg-secondary mb-0" id="' . h($auto_id) . '_help">' . lang('For orders paid after this is switched on: within 3 days of payment, at most 10 labels a run; a refused address shows on its order.') . '</p>
                    </div>';
        }

        require_once(PG_FUNCTIONS_DIR . '/includes/fn/carrier_webhook.php');
        $html .= pg_carrier_webhook_card_row($key, $settings);

        if (pg_label_can($key, 'test')) {
            $html .= '
                    <div class="col-12">
                        <button type="submit" name="label_test" value="' . h($key) . '" class="pg-button pg-button-quiet pg-button-sm"><i class="bi bi-plug" aria-hidden="true"></i>' . lang('Save and test the connection') . '</button>
                    </div>';
        }
    }

    return $html;
}
