<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Payments - which payment drivers exist, and their settings.
 *
 * The contract a driver keeps and the door every caller goes through are in
 * includes/payments/driver.php, loaded with this module. This module knows
 * the drivers: the ones the release ships (pg_payment_builtin_drivers()) and
 * the ones an add-on registers (pg_payment_driver_register()), and it keeps
 * their settings.
 *
 * A driver is one of two kinds, as the payment methods have always been:
 *
 *   card      takes over a value of the Payment Gateway list of the
 *             Credit/Debit Card method (config.ecommerce_payment_gateway). One
 *             is active at a time: the one the list names.
 *   redirect  a payment method of its own beside the card (as PayPal Express
 *             Checkout is), with its own switch and its own orders.payment_method
 *             value.
 *
 * The gateways that are not driver-based (pg_payment_legacy_gateways()) stay
 * in submit_order.php as they are. A card driver whose gateway value is one
 * of them takes that value over; a new value needs a migration step that adds
 * it to the config.ecommerce_payment_gateway list, and a redirect driver's
 * method one that adds it to orders.payment_method, before the driver ships.
 *
 * A driver's settings are kept in connect_apps under 'payment_<key>', as the
 * carriers' and SMS providers' accounts are: the values it declares as secret
 * sealed with the site's key and never drawn back into a form, the others
 * among the options, the switch of a redirect driver as enabled. A driver
 * added later needs no schema change for them. A driver that declares no
 * fields keeps its settings where they already are; a shipped driver that
 * took over a legacy payment says so with 'settings' => 'config', and the
 * card draws nothing for it, not even a redirect driver's switch, because
 * the card's own rows for that service are its settings.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/payments/driver.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/payment_provider.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/payment_earlier.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/transfer_buyer_account.php');

/**
 * The Payment Gateway values the card method takes that no driver serves:
 * their code stays in submit_order.php, untouched.
 *
 * @return array
 */
function pg_payment_legacy_gateways()
{
    return array(
        'Authorize.Net',
        'ClearCommerce',
        'First Data Global Gateway',
        'PayPal Payflow Pro',
        'PayPal Payments Pro',
        'Sage',
        'Stripe',
        'Iyzipay',
    );
}

/**
 * The drivers this release ships, key => definition. A file under
 * includes/payments/ and a line here add one; the key is what the settings
 * are kept under, so it never changes once a store has used the driver.
 *
 *   'example' => array(
 *       'label'   => 'Example Pay',            // as the service writes its name
 *       'kind'    => 'card',                   // or 'redirect'
 *       'gateway' => 'Example Pay',            // card: the Payment Gateway value
 *       'method'  => 'Pay With Example',       // redirect: the orders.payment_method value
 *       'file'    => 'example.php',            // under includes/payments/
 *       'portal'  => 'https://example.com/',   // where the operator finds the keys
 *       'log_name' => 'ExamplePay',            // how the activity log names the
 *                                              // service (default: the label)
 *       'settings' => 'config',                // shipped drivers only: keeps the
 *                                              // config columns and switch the card
 *                                              // already draws (default 'connect')
 *       'csp'     => array(                    // what the checkout page loads from
 *           'script-src'  => array('https://js.example.com'),   // the service while the
 *           'frame-src'   => array('https://js.example.com'),   // driver takes payments
 *           'connect-src' => array('https://api.example.com'),  // (waf_csp_policy())
 *       ),
 *   ),
 *
 * @return array
 */
function pg_payment_builtin_drivers()
{
    return array(
        'iyzico' => array(
            'label'    => 'iyzico',
            'log_name' => 'iyzico',
            'kind'     => 'card',
            'gateway'  => 'Iyzipay',
            'file'     => 'iyzico.php',
            'settings' => 'config',
        ),
        'pay_with_iyzico' => array(
            'label'    => 'Pay with iyzico',
            'log_name' => 'iyzico',
            'kind'     => 'redirect',
            'method'   => 'Pay With Iyzico',
            'file'     => 'iyzico.php',
            'settings' => 'config',
        ),
        'stripe' => array(
            'label'   => 'Stripe',
            'kind'    => 'card',
            'gateway' => 'Stripe PaymentIntents',
            'file'    => 'stripe.php',
            'portal'  => 'https://dashboard.stripe.com/apikeys',
            // Stripe.js opens frames on *.js.stripe.com, and Link (the
            // driver's switch) on link.com; the list is static, so the Link
            // hosts are always there.
            'csp'     => array(
                'script-src'  => array('https://js.stripe.com', 'https://*.js.stripe.com'),
                'frame-src'   => array('https://js.stripe.com', 'https://*.js.stripe.com', 'https://hooks.stripe.com', 'https://link.com', 'https://*.link.com'),
                'connect-src' => array('https://api.stripe.com', 'https://link.com', 'https://*.link.com'),
            ),
        ),
        // The visitor approves on PayPal's own page: nothing is loaded from
        // PayPal into the checkout, so no security policy sources.
        'paypal' => array(
            'label'    => 'PayPal Checkout',
            'log_name' => 'PayPal',
            'kind'     => 'redirect',
            'method'   => 'PayPal Checkout',
            'file'     => 'paypal.php',
            'portal'   => 'https://developer.paypal.com/dashboard/applications',
        ),
        // The visitor pays in PayTR's page, framed in the store's own page,
        // which loads PayTR's frame resizer.
        'paytr' => array(
            'label'  => 'PayTR',
            'kind'   => 'redirect',
            'method' => 'PayTR',
            'file'   => 'paytr.php',
            'portal' => 'https://www.paytr.com/magaza/bilgi',
            'csp'    => array(
                'script-src' => array('https://www.paytr.com'),
                'frame-src'  => array('https://www.paytr.com'),
            ),
        ),
    );
}

/**
 * A definition checked and filled in, or null when it cannot be used.
 *
 * @param mixed  $key
 * @param mixed  $definition
 * @param string $directory where a relative file name is looked for; '' to
 *                          take absolute paths only (an add-on names its own)
 * @return array|null key, label, log_name, kind, gateway, method, file, portal,
 *                    settings, csp (directive => hosts)
 */
function pg_payment_driver_definition_normalize($key, $definition, $directory)
{
    if (!pg_payment_key_valid($key) || !is_array($definition)) {
        return null;
    }

    $text = function ($name) use ($definition) {
        return (isset($definition[$name]) && is_string($definition[$name])) ? trim($definition[$name]) : '';
    };

    $label = $text('label');
    $log_name = $text('log_name');
    $kind = $text('kind');
    $gateway = $text('gateway');
    $method = $text('method');
    $file = $text('file');
    $portal = $text('portal');

    if (($label === '') || !in_array($kind, array('card', 'redirect'), true)) {
        return null;
    }

    // A card driver answers to a gateway value, a redirect driver to a
    // payment method value; both are stored in ENUM columns of 50 or fewer
    // characters.
    if ($kind === 'card') {
        $method = 'Credit/Debit Card';

        if (($gateway === '') || (strlen($gateway) > 50)) {
            return null;
        }
    } else {
        $gateway = '';

        if (($method === '') || (strlen($method) > 50) || in_array($method, array('Credit/Debit Card', 'PayPal Express Checkout', 'Offline Payment'), true)) {
            return null;
        }
    }

    if (!preg_match('/\.php$/', $file) || preg_match('#(^|[\\\\/])\.\.([\\\\/]|$)#', $file)) {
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

    // Only a shipped driver keeps settings outside connect_apps: an add-on has
    // no config column of its own.
    $settings = (($text('settings') === 'config') && ($directory !== '')) ? 'config' : 'connect';

    // Only the directives a payment form needs, and only plain https origins:
    // a value here goes into the site's security header as it is.
    $csp = array();

    if (isset($definition['csp']) && is_array($definition['csp'])) {
        foreach (array('script-src', 'frame-src', 'connect-src') as $directive) {
            $hosts = (isset($definition['csp'][$directive]) && is_array($definition['csp'][$directive])) ? $definition['csp'][$directive] : array();

            foreach ($hosts as $host) {
                if (is_string($host) && (preg_match('#^https://(\*\.)?[a-z0-9]([a-z0-9-]*[a-z0-9])?(\.[a-z0-9]([a-z0-9-]*[a-z0-9])?)+$#', $host) === 1)) {
                    $csp[$directive][] = $host;
                }
            }
        }
    }

    return array(
        'key'      => $key,
        'label'    => $label,
        'log_name' => ($log_name !== '') ? $log_name : $label,
        'kind'     => $kind,
        'gateway'  => $gateway,
        'method'   => $method,
        'file'     => $file,
        'portal'   => $portal,
        'settings' => $settings,
        'csp'      => $csp,
    );
}

/**
 * The drivers registered during this request (add-ons), key => definition.
 *
 * @return array
 */
function &pg_payment_registered_drivers()
{
    static $registered = array();

    return $registered;
}

/**
 * Registers a driver that is not part of the release. The file is named
 * with its full path. Refused when the key, the gateway value or the method
 * value is already taken - a shipped driver is never replaced.
 *
 * @param string $key
 * @param array  $definition as in pg_payment_builtin_drivers(), file absolute
 * @return bool
 */
function pg_payment_driver_register($key, $definition)
{
    $normalized = pg_payment_driver_definition_normalize($key, $definition, '');

    if ($normalized === null) {
        return false;
    }

    foreach (pg_payment_drivers() as $existing) {
        if (($existing['key'] === $normalized['key'])
            || (($normalized['kind'] === 'card') && ($existing['gateway'] === $normalized['gateway']))
            || (($normalized['kind'] === 'redirect') && ($existing['method'] === $normalized['method']))) {
            return false;
        }
    }

    $registered = &pg_payment_registered_drivers();
    $registered[$normalized['key']] = $normalized;

    return true;
}

/**
 * Every driver, the shipped ones first.
 *
 * @return array key => pg_payment_driver_definition_normalize()
 */
function pg_payment_drivers()
{
    static $builtin = null;

    if ($builtin === null) {
        $builtin = array();

        foreach (pg_payment_builtin_drivers() as $key => $definition) {
            $normalized = pg_payment_driver_definition_normalize($key, $definition, PG_FUNCTIONS_DIR . '/includes/payments');

            if ($normalized !== null) {
                $builtin[$key] = $normalized;
            }
        }
    }

    return $builtin + pg_payment_registered_drivers();
}

/**
 * @param string $key
 * @return array|null
 */
function pg_payment_driver($key)
{
    $drivers = pg_payment_drivers();

    return (is_string($key) && isset($drivers[$key])) ? $drivers[$key] : null;
}

/**
 * A driver's label for a sentence or a line, '' when the key names no driver
 * (an order placed without a gateway, a driver no longer installed), so a
 * caller never indexes pg_payment_driver()'s null.
 *
 * @param string $key driver key
 * @return string
 */
function pg_payment_driver_label($key)
{
    $definition = pg_payment_driver($key);

    return is_array($definition) ? (string) $definition['label'] : '';
}

/**
 * The card driver that serves a Payment Gateway value.
 *
 * @param string $gateway config.ecommerce_payment_gateway
 * @return string driver key, '' when the gateway is not driver-based
 */
function pg_payment_driver_for_gateway($gateway)
{
    foreach (pg_payment_drivers() as $key => $definition) {
        if (($definition['kind'] === 'card') && ($definition['gateway'] === (string) $gateway)) {
            return $key;
        }
    }

    return '';
}

/**
 * The redirect driver that serves a payment method value.
 *
 * @param string $method orders.payment_method
 * @return string driver key, '' when no driver serves it
 */
function pg_payment_driver_for_method($method)
{
    foreach (pg_payment_drivers() as $key => $definition) {
        if (($definition['kind'] === 'redirect') && ($definition['method'] === (string) $method)) {
            return $key;
        }
    }

    return '';
}

/**
 * Loads one driver's functions, once.
 *
 * @param string $key
 * @return bool false for a key no loadable driver answers to
 */
function pg_payment_load($key)
{
    static $loaded = array();

    if (is_string($key) && isset($loaded[$key])) {
        return true;
    }

    $definition = pg_payment_driver($key);

    if (($definition === null) || !is_file($definition['file'])) {
        return false;
    }

    require_once($definition['file']);

    if (!function_exists(pg_payment_function_name($key, 'capabilities'))) {
        return false;
    }

    $loaded[$key] = true;

    return true;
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
function pg_payment_settings_key($key)
{
    return 'payment_' . $key;
}

/**
 * The name a driver's field is posted under. Neither a key nor a field name
 * holds two underscores in a row, so the double one keeps every pair apart.
 *
 * @param string $key
 * @param string $field a field name, or 'present' / 'enabled' / 'row'
 * @return string
 */
function pg_payment_input_name($key, $field)
{
    return 'payment_' . $key . '__' . $field;
}

/**
 * The settings a driver declares, checked: each field once, of a known type,
 * with what its type needs. A field that cannot be drawn is left out rather
 * than drawn wrong.
 *
 * A field: name (lowercase, a letter first), type (text, secret, select,
 * switch), label (already translated), help, required (when the driver is
 * the active one), options (select: value => label), default, max_length
 * (text and secret, 1-1000, 255 when not given), group (a heading drawn
 * before the field), unavailable (switch: why it cannot be turned on now; it
 * is drawn off and stored off), pattern (text and secret: a regular
 * expression a newly typed value must match, so a key typed into another
 * key's box is refused).
 *
 * @param mixed $fields what pg_payment_<key>_fields() returned
 * @return array list
 */
function pg_payment_fields_normalize($fields)
{
    if (!is_array($fields)) {
        return array();
    }

    $normalized = array();
    // Taken by the card's own inputs (pg_payment_input_name()).
    $names = array('present' => true, 'enabled' => true, 'row' => true, 'callback' => true);

    foreach ($fields as $field) {
        if (!is_array($field) || !isset($field['name']) || !is_string($field['name'])) {
            continue;
        }

        $name = $field['name'];

        if ((preg_match('/^[a-z][a-z0-9]*(_[a-z0-9]+)*$/', $name) !== 1) || (strlen($name) > 40) || isset($names[$name])) {
            continue;
        }

        $type = (isset($field['type']) && is_string($field['type'])) ? $field['type'] : 'text';
        $label = (isset($field['label']) && is_string($field['label'])) ? trim($field['label']) : '';

        if (!in_array($type, array('text', 'secret', 'select', 'switch'), true) || ($label === '')) {
            continue;
        }

        $default = (isset($field['default']) && is_scalar($field['default'])) ? (string) $field['default'] : '';
        $options = array();

        if ($type === 'select') {
            if (isset($field['options']) && is_array($field['options'])) {
                foreach ($field['options'] as $value => $option_label) {
                    if (is_scalar($option_label) && ((string) $option_label !== '')) {
                        $options[(string) $value] = (string) $option_label;
                    }
                }
            }

            if (!$options) {
                continue;
            }

            if (!array_key_exists($default, $options)) {
                $default = (string) key($options);
            }
        } elseif ($type === 'switch') {
            $default = ($default === '1') ? '1' : '';
        }

        $max_length = (isset($field['max_length']) && is_int($field['max_length'])) ? $field['max_length'] : 255;

        $normalized[] = array(
            'name'       => $name,
            'type'       => $type,
            'label'      => $label,
            'help'       => (isset($field['help']) && is_string($field['help'])) ? trim($field['help']) : '',
            'required'   => (isset($field['required']) && ($field['required'] === true)) && ($type !== 'switch'),
            'options'    => $options,
            'default'    => ($type === 'secret') ? '' : $default,
            'max_length' => min(1000, max(1, $max_length)),
            'group'      => (isset($field['group']) && is_string($field['group'])) ? trim($field['group']) : '',
            'unavailable' => (($type === 'switch') && isset($field['unavailable']) && is_string($field['unavailable'])) ? trim($field['unavailable']) : '',
            'pattern'     => (in_array($type, array('text', 'secret'), true) && isset($field['pattern']) && is_string($field['pattern']) && (@preg_match($field['pattern'], '') !== false)) ? $field['pattern'] : '',
        );

        $names[$name] = true;
    }

    return $normalized;
}

/**
 * A driver's fields.
 *
 * @param string $key
 * @return array pg_payment_fields_normalize()
 */
function pg_payment_fields($key)
{
    $function = pg_payment_function_name((string) $key, 'fields');

    if (!pg_payment_load($key) || !function_exists($function)) {
        return array();
    }

    try {
        return pg_payment_fields_normalize(call_user_func($function));
    } catch (\Throwable $exception) {
        return array();
    }
}

/**
 * A driver's stored settings, read once per request.
 *
 * @param string $key
 * @param bool   $fresh read again (after a save)
 * @return array values (field => text), secrets (field => text; only what
 *               this site's key can read), secret_stored, readable (false
 *               when secrets are stored and the site's key cannot read them),
 *               enabled, exists
 */
function pg_payment_settings($key, $fresh = false)
{
    static $cache = array();

    if (!$fresh && isset($cache[$key])) {
        return $cache[$key];
    }

    $row = pg_connect_schema_ready()
        ? db_item("SELECT secret, options, enabled FROM connect_apps WHERE provider = '" . e(pg_payment_settings_key($key)) . "'")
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

    $cache[$key] = $settings;

    return $settings;
}

/**
 * One setting of a driver, for the driver to read: the stored value, the
 * field's default when none is stored, '' for a field it does not declare.
 *
 * @param string $key
 * @param string $name
 * @return string
 */
function pg_payment_setting($key, $name)
{
    $settings = pg_payment_settings($key);

    if (isset($settings['secrets'][$name])) {
        return $settings['secrets'][$name];
    }

    if (isset($settings['values'][$name])) {
        return $settings['values'][$name];
    }

    foreach (pg_payment_fields($key) as $field) {
        if ($field['name'] === $name) {
            return $field['default'];
        }
    }

    return '';
}

/**
 * What a post of the Ecommerce card asks for one driver, decided from the
 * post and the stored settings alone: no database, no service.
 *
 * Only the drivers whose fields were on the posted form are decided: a form
 * without them says nothing about that driver. An empty secret keeps the
 * stored one. A value outside a select's options keeps the stored one (or
 * the default). A required field is required only of the driver that is
 * about to take payments: the selected card gateway, or a redirect driver
 * switched on.
 *
 * @param array $definition pg_payment_driver()
 * @param array $fields     pg_payment_fields()
 * @param array $post
 * @param array $stored     pg_payment_settings()
 * @param bool  $selected   card: the posted form selects this driver's gateway
 *                          with the card method on
 * @return array posted, values, secrets (only the newly typed ones),
 *               enabled, active, changed, marks (input name => sentence)
 */
function pg_payment_settings_decide($definition, $fields, $post, $stored, $selected)
{
    $key = $definition['key'];

    if (!is_array($post) || !isset($post[pg_payment_input_name($key, 'present')])) {
        return array('posted' => false);
    }

    $posted = function ($name) use ($post, $key) {
        $input = pg_payment_input_name($key, $name);

        return (isset($post[$input]) && is_string($post[$input])) ? $post[$input] : '';
    };

    $enabled = ($definition['kind'] === 'card') || ($posted('enabled') === '1');
    $active = ($definition['kind'] === 'card') ? (bool) $selected : $enabled;

    $values = array();
    $secrets = array();
    $marks = array();

    foreach ($fields as $field) {
        $name = $field['name'];
        $input = pg_payment_input_name($key, $name);
        $raw = $posted($name);
        $label = h($field['label']);

        switch ($field['type']) {
            case 'secret':
                $typed = trim($raw);

                if ($typed !== '') {
                    if (mb_strlen($typed) > $field['max_length']) {
                        $marks[$input] = lang(array('string' => '{var:1} is too long.', 'vars' => array($label)));
                    } elseif (($field['pattern'] ?? '') !== '' && (preg_match($field['pattern'], $typed) !== 1)) {
                        $marks[$input] = lang(array('string' => '{var:1} is not in the expected form.', 'vars' => array($label)));
                    }

                    if (!isset($stored['secrets'][$name]) || ($stored['secrets'][$name] !== $typed)) {
                        $secrets[$name] = $typed;
                    }
                } elseif ($field['required'] && $active && !isset($stored['secrets'][$name])) {
                    $marks[$input] = lang(array('string' => '{var:1} is required.', 'vars' => array($label)));
                }

                break;

            case 'select':
                if (array_key_exists($raw, $field['options'])) {
                    $values[$name] = $raw;
                } elseif (isset($stored['values'][$name]) && array_key_exists($stored['values'][$name], $field['options'])) {
                    $values[$name] = $stored['values'][$name];
                } else {
                    $values[$name] = $field['default'];
                }

                break;

            case 'switch':
                // A switch that cannot be on now is stored off, whatever came.
                $values[$name] = (($raw === '1') && empty($field['unavailable'])) ? '1' : '';

                break;

            default:
                $value = trim($raw);

                if (mb_strlen($value) > $field['max_length']) {
                    $marks[$input] = lang(array('string' => '{var:1} is too long.', 'vars' => array($label)));
                } elseif (($value !== '') && (($field['pattern'] ?? '') !== '') && (preg_match($field['pattern'], $value) !== 1)
                    && (!isset($stored['values'][$name]) || ((string) $stored['values'][$name] !== $value))) {
                    // Only a value typed now: one saved before stays savable.
                    $marks[$input] = lang(array('string' => '{var:1} is not in the expected form.', 'vars' => array($label)));
                } elseif ($field['required'] && $active && ($value === '')) {
                    $marks[$input] = lang(array('string' => '{var:1} is required.', 'vars' => array($label)));
                }

                $values[$name] = $value;
        }
    }

    // Only a change is written. A driver never set up gets no row while
    // every value is still its default, so an unrelated save of the card
    // does not create one.
    if (!empty($stored['exists'])) {
        $compare = isset($stored['values']) ? $stored['values'] : array();
        $changed = ($enabled !== !empty($stored['enabled']));
    } else {
        $compare = array();

        foreach ($fields as $field) {
            $compare[$field['name']] = $field['default'];
        }

        $changed = ($definition['kind'] === 'redirect') && $enabled;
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
        'active'  => $active,
        'changed' => $changed,
        'marks'   => $marks,
    );
}

/**
 * Checks the drivers' fields of a post of the Ecommerce card and marks what
 * is refused, before anything on the card is written.
 *
 * @param array    $post     $_POST
 * @param liveform $liveform
 * @return array key => pg_payment_settings_decide(), for pg_payment_settings_save()
 */
function pg_payment_settings_check($post, $liveform)
{
    $decisions = array();

    $gateway = (isset($post['ecommerce_payment_gateway']) && is_string($post['ecommerce_payment_gateway'])) ? $post['ecommerce_payment_gateway'] : '';
    $card_on = isset($post['ecommerce_credit_debit_card']) && ((string) $post['ecommerce_credit_debit_card'] === '1');

    foreach (pg_payment_drivers() as $key => $definition) {
        $all_fields = pg_payment_fields($key);
        $paged = pg_payment_driver_has_page($key);

        // The keys of a driver with a page of Connections are written there;
        // the card decides the store's choices alone.
        $fields = $paged ? pg_payment_fields_part($all_fields, 'card') : $all_fields;
        $settings = pg_payment_settings($key);

        $decision = pg_payment_settings_decide($definition, $fields, $post, $settings, $card_on && ($definition['gateway'] === $gateway));

        if (!$decision['posted']) {
            continue;
        }

        foreach ($decision['marks'] as $input => $sentence) {
            $liveform->mark_error($input, $sentence);
        }

        // Newly chosen, or switched on, while its keys are missing; an
        // unchanged choice always saves.
        if ($paged) {
            $was_active = ($definition['kind'] === 'card')
                ? ($gateway === (defined('ECOMMERCE_PAYMENT_GATEWAY') ? (string) ECOMMERCE_PAYMENT_GATEWAY : ''))
                : $settings['enabled'];
            $refusal = pg_payment_driver_choice_refusal($definition, $all_fields, $settings, $decision['active'], $was_active);

            if ($refusal !== '') {
                $liveform->mark_error(($definition['kind'] === 'card') ? 'ecommerce_payment_gateway' : pg_payment_input_name($key, 'enabled'), $refusal);
            }
        }

        $first = $fields ? pg_payment_input_name($key, $fields[0]['name']) : pg_payment_input_name($key, 'enabled');

        if ($decision['changed'] && !pg_connect_schema_ready()) {
            $liveform->mark_error($first, lang('The database has not been upgraded yet. Run the software update first.'));
        } elseif (($decision['secrets'] !== array()) && !pg_connect_can_seal()) {
            $liveform->mark_error(pg_payment_input_name($key, (string) key($decision['secrets'])), lang('This site has no encryption key, so it cannot keep the keys of a payment service.'));
        }

        $decisions[$key] = $decision;
    }

    return $decisions;
}

/**
 * Writes what pg_payment_settings_check() decided, for the drivers whose
 * settings changed.
 *
 * @param array $decisions pg_payment_settings_check()
 * @param int   $user_id
 * @return void
 */
function pg_payment_settings_save($decisions, $user_id)
{
    foreach ($decisions as $key => $decision) {
        if (!empty($decision['posted']) && $decision['changed']) {
            pg_payment_settings_store($key, $decision['values'], $decision['secrets'], $decision['enabled'], $user_id);
        }
    }
}

/**
 * Stores a driver's settings. The secrets given are added to the stored
 * ones; a stored secret is never cleared here, so a save of a form that
 * never draws secrets back cannot lose them.
 *
 * @param string $key
 * @param array  $values  field => text
 * @param array  $secrets field => text, only the newly typed ones
 * @param bool   $enabled
 * @param int    $user_id
 * @return bool false when the settings cannot be kept here (no upgraded
 *              database, or secrets and no encryption key)
 */
function pg_payment_settings_store($key, $values, $secrets, $enabled, $user_id)
{
    if (!pg_connect_schema_ready() || (pg_payment_driver($key) === null)) {
        return false;
    }

    if ($secrets && !pg_connect_can_seal()) {
        return false;
    }

    $provider = pg_payment_settings_key($key);
    $existing = db_item("SELECT secret, options FROM connect_apps WHERE provider = '" . e($provider) . "'");
    $sealed = is_array($existing) ? (string) $existing['secret'] : '';

    // The card and the driver's page of Connections each write their own
    // fields: the values of the other are kept.
    $stored_options = is_array($existing) ? json_decode((string) $existing['options'], true) : null;
    $values = array_merge(is_array($stored_options) ? array_filter($stored_options, 'is_scalar') : array(), $values);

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

    pg_payment_settings($key, true);

    return true;
}

/**
 * A driver's fields as the Ecommerce card draws them: secrets never drawn
 * back, a hidden marker so the save knows the fields were on the form.
 *
 * @param array $definition pg_payment_driver()
 * @param array $fields     pg_payment_fields()
 * @param array $settings   pg_payment_settings()
 * @param bool  $with_keys  the keys' lines too (where the keys are, the
 *                          webhook address); false where the keys are typed
 *                          on the driver's page of Connections
 * @return string
 */
function pg_payment_settings_fields_html($definition, $fields, $settings, $with_keys = true)
{
    $key = $definition['key'];

    $html = '
                                                                                        <input type="hidden" name="' . h(pg_payment_input_name($key, 'present')) . '" value="1"/>';

    if (!$with_keys) {
        return $html . pg_payment_settings_inputs_html($key, $fields, $settings);
    }

    if (!$settings['readable']) {
        $html .= '
                                                                                        <div class="col-12"><div class="alert theme-warning mb-0">' . lang(array(
                                                                                            'string' => 'The stored keys of {var:1} cannot be read with this site\'s encryption key. Enter them again.',
                                                                                            'vars'   => array(h($definition['label'])))) . '</div></div>';
    }

    if ($definition['portal'] !== '') {
        $html .= '
                                                                                        <div class="col-12 form-text">' . lang(array(
                                                                                            'string' => 'The keys are in your {var:1} account.',
                                                                                            'vars'   => array('<a href="' . h($definition['portal']) . '" target="_blank" rel="noopener">' . h($definition['label']) . '</a>'))) . '</div>';
    }

    // A service that sends its own messages needs this site's address
    // entered on its side; the operator copies it from here.
    if (pg_payment_can($key, 'notify')) {
        $html .= '
                                                                                        <div class="col-12">
                                                                                            <label class="form-label" for="' . h(pg_payment_input_name($key, 'callback')) . '">' . h(lang('Webhook Address')) . '</label>
                                                                                            <input class="form-control" type="text" id="' . h(pg_payment_input_name($key, 'callback')) . '" value="' . h(pg_payment_callback_url($key)) . '" readonly="readonly"/>
                                                                                            <div class="form-text">' . h(lang(array(
                                                                                                'string' => 'Add this address as a webhook endpoint in your {var:1} account.',
                                                                                                'vars'   => array($definition['label'])))) . '</div>
                                                                                        </div>';
    }

    return $html . pg_payment_settings_inputs_html($key, $fields, $settings);
}

/**
 * A driver's inputs, one per field: a secret is never drawn back; a switch
 * that cannot be on now is drawn off and disabled, its reason in place of its
 * help.
 *
 * @param string $key
 * @param array  $fields   pg_payment_fields()
 * @param array  $settings pg_payment_settings()
 * @return string
 */
function pg_payment_settings_inputs_html($key, $fields, $settings)
{
    $html = '';
    $group = '';

    foreach ($fields as $field) {
        $id = pg_payment_input_name($key, $field['name']);
        $value = isset($settings['values'][$field['name']]) ? $settings['values'][$field['name']] : $field['default'];
        $unavailable = isset($field['unavailable']) ? $field['unavailable'] : '';
        $text = ($unavailable !== '') ? $unavailable : $field['help'];
        $help = ($text !== '') ? '
                                                                                            <div class="form-text">' . h($text) . '</div>' : '';

        if (isset($field['group']) && ($field['group'] !== '') && ($field['group'] !== $group)) {
            $group = $field['group'];
            $html .= '
                                                                                        <div class="col-12"><h3 class="pg-group-label mb-0">' . h($group) . '</h3></div>';
        }

        switch ($field['type']) {
            case 'switch':
                $state = ($unavailable !== '') ? ' disabled="disabled"' : (($value === '1') ? ' checked="checked"' : '');

                $html .= '
                                                                                        <div class="col-12">
                                                                                            <div class="d-flex align-items-center gap-5">
                                                                                                <input type="checkbox" class="pg-switch" value="1"' . $state . ' id="' . h($id) . '" name="' . h($id) . '"/>
                                                                                                <label class="pg-text-2" for="' . h($id) . '">' . h($field['label']) . '</label>
                                                                                            </div>' . $help . '
                                                                                        </div>';
                break;

            case 'select':
                $options = '';

                foreach ($field['options'] as $option => $option_label) {
                    $options .= '<option value="' . h($option) . '"' . (((string) $option === $value) ? ' selected="selected"' : '') . '>' . h($option_label) . '</option>';
                }

                $html .= '
                                                                                        <div class="pg-f-md">
                                                                                            <label class="form-label" for="' . h($id) . '">' . h($field['label']) . '</label>
                                                                                            <select class="form-control" id="' . h($id) . '" name="' . h($id) . '">' . $options . '</select>' . $help . '
                                                                                        </div>';
                break;

            case 'secret':
                $placeholder = isset($settings['secrets'][$field['name']])
                    ? ' placeholder="' . h(lang('Stored. Leave empty to keep it.')) . '"'
                    : '';

                $html .= '
                                                                                        <div class="pg-f-lg">
                                                                                            <label class="form-label" for="' . h($id) . '">' . h($field['label']) . '</label>
                                                                                            <input class="form-control" type="password" id="' . h($id) . '" name="' . h($id) . '" value="" maxlength="' . (int) $field['max_length'] . '" autocomplete="new-password"' . $placeholder . '/>' . $help . '
                                                                                        </div>';
                break;

            default:
                $html .= '
                                                                                        <div class="pg-f-lg">
                                                                                            <label class="form-label" for="' . h($id) . '">' . h($field['label']) . '</label>
                                                                                            <input class="form-control" type="text" id="' . h($id) . '" name="' . h($id) . '" value="' . h($value) . '" maxlength="' . (int) $field['max_length'] . '" autocomplete="off"/>' . $help . '
                                                                                        </div>';
        }
    }

    return $html;
}

/**
 * The address a driver's service posts its own messages to
 * (payment_callback.php, notify()).
 *
 * @param string $key
 * @return string
 */
function pg_payment_callback_url($key)
{
    // init.php defines the site's address; without it (a unit test run) the
    // address is relative.
    $base = defined('URL_SCHEME') ? URL_SCHEME . HOSTNAME_SETTING . PATH . SOFTWARE_DIRECTORY : '';

    return $base . '/payment_callback.php?driver=' . rawurlencode((string) $key);
}

/**
 * The Payment Gateway options of the card drivers whose gateway the list
 * does not already carry.
 *
 * @param string $gateway the stored gateway
 * @return string
 */
function pg_payment_settings_gateway_options($gateway)
{
    $html = '';

    foreach (pg_payment_drivers() as $definition) {
        if (($definition['kind'] === 'card') && !in_array($definition['gateway'], pg_payment_legacy_gateways(), true)) {
            $html .= '<option value="' . h($definition['gateway']) . '"' . (($definition['gateway'] === (string) $gateway) ? ' selected="selected"' : '') . '>' . h($definition['label']) . '</option>';
        }
    }

    return $html;
}

/**
 * The card drivers' fields inside the Payment Gateway box, each shown while
 * its gateway is selected (show_or_hide_ecommerce_payment_gateway() in
 * backend.src.js switches them by data-pg-payment-gateway).
 *
 * @param string $gateway      the stored gateway
 * @param bool   $card_enabled the Credit/Debit Card method is on
 * @return string
 */
function pg_payment_settings_card_rows($gateway, $card_enabled)
{
    $html = '';

    foreach (pg_payment_drivers() as $key => $definition) {
        // A shipped driver that keeps its keys in config columns may still
        // have fields of its own (iyzico's stored-card renewals switch).
        $fields = ($definition['kind'] === 'card') ? pg_payment_fields($key) : array();

        if (!$fields) {
            continue;
        }

        $shown = $card_enabled && ($definition['gateway'] === (string) $gateway);

        $html .= '
                                                                                        <div class="col-12" data-pg-payment-gateway="' . h($definition['gateway']) . '"' . ($shown ? '' : ' style="display: none"') . '>
                                                                                            <div class="row gy-5">' . pg_payment_settings_card_fields_html($definition, $fields, pg_payment_settings($key)) . '
                                                                                            </div>
                                                                                        </div>';
    }

    return $html;
}

/**
 * The redirect drivers, each a payment method with its own switch.
 *
 * @return string
 */
function pg_payment_settings_redirect_rows()
{
    $html = '';

    foreach (pg_payment_drivers() as $key => $definition) {
        if (($definition['kind'] !== 'redirect') || ($definition['settings'] !== 'connect')) {
            continue;
        }

        $settings = pg_payment_settings($key);
        $switch = pg_payment_input_name($key, 'enabled');

        $html .= '
                    <div class="col-12" id="' . h($switch) . '_cell">
                        <div class="d-flex align-items-center gap-5">
                            <input type="checkbox" class="pg-switch" value="1"' . ($settings['enabled'] ? ' checked="checked"' : '') . ' id="' . h($switch) . '" name="' . h($switch) . '" data-pg-feedback-in="' . h($switch) . '_cell"/>
                            <label class="pg-group-label mb-0" for="' . h($switch) . '">' . h($definition['label']) . '</label>
                        </div>
                    </div>' . pg_payment_settings_card_fields_html($definition, pg_payment_fields($key), $settings);
    }

    return $html;
}


/* ---------------------------------------------------------------------------
   Checkout payment methods: the one list every checkout screen offers
   --------------------------------------------------------------------------- */

/**
 * The payment methods the store has always had, as orders.payment_method
 * stores them, in the order the checkout lists them. Each has its own switch
 * on the Ecommerce card (config), Pay With Iyzico included: its driver keeps
 * the config switch ('settings' => 'config').
 *
 * @return array
 */
function pg_payment_builtin_methods()
{
    return array('Credit/Debit Card', 'PayPal Express Checkout', 'Pay With Iyzico', 'Offline Payment');
}

/**
 * The payment methods of the redirect drivers whose switch is the Ecommerce
 * card's driver row (settings in connect_apps), in registration order.
 *
 * @param bool $enabled_only only the drivers switched on
 * @return array method => driver key
 */
function pg_payment_driver_methods($enabled_only = false)
{
    $methods = array();

    foreach (pg_payment_drivers() as $key => $definition) {
        if (($definition['kind'] !== 'redirect') || ($definition['settings'] !== 'connect')
            || in_array($definition['method'], pg_payment_builtin_methods(), true)) {
            continue;
        }

        if ($enabled_only) {
            $settings = pg_payment_settings($key);

            if (!$settings['enabled']) {
                continue;
            }
        }

        $methods[$definition['method']] = $key;
    }

    return $methods;
}

/**
 * Whether a redirect driver's method is offered at the checkout: switched on
 * with every required key stored. Disconnect on its page of Connections
 * removes the keys and keeps the switch, and a driver without its keys would
 * only fail at the provider. Pure.
 *
 * @param array $fields   pg_payment_fields()
 * @param array $settings pg_payment_settings()
 * @return bool
 */
function pg_payment_driver_offered($fields, $settings)
{
    return !empty($settings['enabled']) && pg_payment_driver_keys_complete($fields, $settings);
}

/**
 * The payment methods of the redirect drivers the checkout offers: switched
 * on with their keys stored (pg_payment_driver_offered()).
 *
 * @return array method => driver key
 */
function pg_payment_checkout_driver_keys()
{
    $methods = array();

    foreach (pg_payment_driver_methods(true) as $method => $key) {
        if (pg_payment_driver_offered(pg_payment_fields($key), pg_payment_settings($key))) {
            $methods[$method] = $key;
        }
    }

    return $methods;
}

/**
 * Every value orders.payment_method can carry from a checkout: the built-in
 * methods, then the redirect drivers' methods, switched on or not.
 *
 * @return array
 */
function pg_payment_method_values()
{
    return array_values(array_unique(array_merge(pg_payment_builtin_methods(), array_keys(pg_payment_driver_methods()))));
}

/**
 * The name a visitor reads for a payment method: the translation of a
 * built-in method, the driver's own label (as the service writes its name)
 * for a driver's method, the value itself for anything else.
 *
 * @param string $method
 * @return string
 */
function pg_payment_method_label($method)
{
    $method = (string) $method;

    // The stored value keeps its old capital; the service writes its name small.
    if ($method === 'Pay With Iyzico') {
        return lang('Pay with iyzico');
    }

    if (in_array($method, pg_payment_builtin_methods(), true)) {
        return lang($method);
    }

    $key = pg_payment_driver_for_method($method);
    $definition = ($key !== '') ? pg_payment_driver($key) : null;

    return ($definition !== null) ? $definition['label'] : $method;
}

/**
 * The name the customer reads for a placed order's payment method: "Put it
 * on my account" for an order on the ERP account, whatever the session says;
 * for another offline payment the name the checkout page gave it, while the
 * session still has one and it is not the account's; else
 * pg_payment_method_label(). Pure.
 *
 * @param string      $payment_method orders.payment_method
 * @param bool|int    $on_account     orders.erp_on_account
 * @param string|null $session_label  the checkout's offline payment label
 * @return string plain text
 */
function pg_order_payment_name($payment_method, $on_account, $session_label)
{
    if ((string) $payment_method === 'Offline Payment') {
        $account_label = lang('Put it on my account');
        $session_label = (string) $session_label;

        if ((bool) (int) $on_account) {
            return $account_label;
        }

        if (($session_label !== '') && ($session_label !== $account_label)) {
            return $session_label;
        }
    }

    return pg_payment_method_label($payment_method);
}

/**
 * pg_order_payment_name() of an order, with this visit's session.
 *
 * @param int    $order_id
 * @param string $payment_method orders.payment_method
 * @return string plain text
 */
function pg_order_payment_name_of($order_id, $payment_method)
{
    $on_account = ((string) $payment_method === 'Offline Payment') && pg_schema_has('orders', 'erp_on_account')
        ? (int) db_value("SELECT erp_on_account FROM orders WHERE id = '" . (int) $order_id . "'")
        : 0;

    return pg_transfer_order_name(pg_order_payment_name($payment_method, $on_account, $_SESSION['ecommerce']['offline_payment_label'] ?? ''), $order_id);
}

/**
 * The method an order's customer screens and receipt name. '' for an order
 * with nothing to pay (total 0): a method chosen before a code or a gift card
 * took the total to 0 stays in orders.payment_method, and naming it asked for
 * a bank transfer nobody owes. A priced recurring line is still charged with
 * the method, so it keeps the name. The query runs only for a total of 0.
 *
 * @param array     $order     orders row: id, total and payment_method
 * @param bool|null $recurring it has a priced recurring line; null reads it
 * @return string
 */
function pg_order_payment_method_shown(array $order, $recurring = null): string
{
    $payment_method = (string) ($order['payment_method'] ?? '');

    if (($payment_method === '') || !isset($order['total']) || ((int) round((float) $order['total']) > 0)) {
        return $payment_method;
    }

    if ($recurring === null) {
        $recurring = (int) db_value("SELECT COUNT(*) FROM order_items
            INNER JOIN products ON products.id = order_items.product_id
            WHERE order_items.order_id = '" . (int) ($order['id'] ?? 0) . "'
                AND products.recurring = 1 AND order_items.price > 0") > 0;
    }

    return $recurring ? $payment_method : '';
}

/**
 * Whether a card order's card_type names the method that paid rather than a
 * card's brand: the Stripe driver keeps iDEAL, Klarna, SEPA Direct Debit,
 * BLIK, Link, ... there (pg_payment_stripe_card_details()). The order has no
 * card then, so its screens say "Paid with" and draw no card number. Only a
 * name equal to one of the driver's own counts; a brand never does.
 *
 * @param string $payment_method orders.payment_method
 * @param string $card_type      orders.card_type
 * @return bool
 */
function pg_order_paid_with_method($payment_method, $card_type)
{
    $card_type = (string) $card_type;

    if (((string) $payment_method !== 'Credit/Debit Card') || ($card_type === '') || !pg_payment_load('stripe')) {
        return false;
    }

    return in_array($card_type, pg_payment_stripe_paid_method_names(), true);
}

/**
 * Which payment methods an order is offered, decided from the switches
 * alone: no database, no constants.
 *
 * The order is the checkout's: the card, PayPal Express Checkout, Pay With
 * Iyzico, the redirect drivers, Offline Payment. A redirect method (PayPal,
 * Pay With Iyzico, a driver's) takes one payment and cannot charge a
 * subscription again, so an order with a recurring line gets none. Offline
 * Payment is offered only when the order may be paid offline (its products
 * allow it, or the page always allows it).
 *
 * @param array $switches        built-in method => bool (pg_payment_builtin_switches())
 * @param array $driver_methods  the methods of the redirect drivers offered (switched on, keys stored)
 * @param bool  $recurring       the order has a recurring line
 * @param bool  $offline_allowed the order may be paid offline
 * @return array methods
 */
function pg_payment_checkout_methods_decide($switches, $driver_methods, $recurring, $offline_allowed)
{
    $on = function ($method) use ($switches) {
        return !empty($switches[$method]);
    };

    $methods = array();

    if ($on('Credit/Debit Card')) {
        $methods[] = 'Credit/Debit Card';
    }

    if (!$recurring) {
        foreach (array('PayPal Express Checkout', 'Pay With Iyzico') as $method) {
            if ($on($method)) {
                $methods[] = $method;
            }
        }

        foreach ((array) $driver_methods as $method) {
            if (is_string($method) && ($method !== '') && !in_array($method, pg_payment_builtin_methods(), true)
                && !in_array($method, $methods, true)) {
                $methods[] = $method;
            }
        }
    }

    if ($on('Offline Payment') && $offline_allowed) {
        $methods[] = 'Offline Payment';
    }

    return $methods;
}

/**
 * The card brands the store's config switches on, as the brand constants
 * hold them (the database's '1' or '0'; undefined reads as off).
 *
 * @return array brand label => config value, in the settings form's order
 */
function pg_payment_card_brand_config()
{
    $config = array();

    foreach (array(
        'Visa'             => 'ECOMMERCE_VISA',
        'MasterCard'       => 'ECOMMERCE_MASTERCARD',
        'American Express' => 'ECOMMERCE_AMERICAN_EXPRESS',
        'Diners Club'      => 'ECOMMERCE_DINERS_CLUB',
        'Discover'         => 'ECOMMERCE_DISCOVER_CARD',
        'Troy'             => 'ECOMMERCE_TROY',
    ) as $label => $constant) {
        $config[$label] = defined($constant) ? constant($constant) : '';
    }

    return $config;
}

/**
 * The card brands accepted: each whose config value is on. The value is
 * compared loosely, since a config column reads back as the string '1'.
 * Pure.
 *
 * @param array $config brand label => config value
 * @return array brand labels, in the order given
 */
function pg_payment_card_brands_accepted($config)
{
    $brands = array();

    foreach ((array) $config as $label => $value) {
        if (is_scalar($value) && ($value == true)) {
            $brands[] = (string) $label;
        }
    }

    return $brands;
}

/**
 * The config constants that hold the keys a built-in method pays with: what
 * submit_order.php signs a PayPal Express Checkout request with, and what
 * the iyzico driver does (pg_payment_iyzico_settings()). Each service has one
 * set of keys; its mode changes only the address asked. None for the card,
 * whose gateway is judged elsewhere, and for Offline Payment. Pure.
 *
 * @param string $method
 * @return array constant names
 */
function pg_payment_builtin_key_constants($method)
{
    $constants = array(
        'PayPal Express Checkout' => array('ECOMMERCE_PAYPAL_EXPRESS_CHECKOUT_API_USERNAME', 'ECOMMERCE_PAYPAL_EXPRESS_CHECKOUT_API_PASSWORD', 'ECOMMERCE_PAYPAL_EXPRESS_CHECKOUT_API_SIGNATURE'),
        'Pay With Iyzico'         => array('ECOMMERCE_IYZIPAY_API_KEY', 'ECOMMERCE_IYZIPAY_SECRET_KEY'),
    );

    return $constants[(string) $method] ?? array();
}

/**
 * Whether every key a built-in method pays with is stored. A sealed secret
 * the site's key cannot open is '' in its constant, so it counts as missing.
 *
 * @param string     $method
 * @param array|null $config constant => value; null reads the constants
 * @return bool
 */
function pg_payment_builtin_keys_stored($method, $config = null)
{
    foreach (pg_payment_builtin_key_constants($method) as $constant) {
        $value = ($config === null) ? (defined($constant) ? constant($constant) : '') : ($config[$constant] ?? '');

        if (trim((string) $value) === '') {
            return false;
        }
    }

    return true;
}

/**
 * Whether a built-in method can be offered at the checkout: switched on with
 * its keys stored. Disconnect on a page of Connections removes the keys and
 * keeps the switch, and a method without its keys would only fail at the
 * provider. The checkout pages, the submit and every list of the methods ask
 * this one (the redirect drivers: pg_payment_driver_offered()).
 *
 * @param string     $method
 * @param array|null $config constant => value; null reads the constants
 * @param bool       $keys   false asks for the switch alone
 * @return bool
 */
function pg_payment_builtin_offered($method, $config = null, $keys = true)
{
    $switches = array(
        'Credit/Debit Card'       => 'ECOMMERCE_CREDIT_DEBIT_CARD',
        'PayPal Express Checkout' => 'ECOMMERCE_PAYPAL_EXPRESS_CHECKOUT',
        'Pay With Iyzico'         => 'ECOMMERCE_PAY_WITH_IYZICO',
        'Offline Payment'         => 'ECOMMERCE_OFFLINE_PAYMENT',
    );
    $switch = $switches[(string) $method] ?? '';

    if ($switch === '') {
        return false;
    }

    $on = ($config === null) ? (defined($switch) ? constant($switch) : false) : ($config[$switch] ?? false);

    return ($on == true) && (!$keys || pg_payment_builtin_keys_stored($method, $config));
}

/**
 * Whether each built-in method can be offered, from the store's config
 * (pg_payment_builtin_offered()). With $card_brands the card counts as on
 * only while at least one card brand is accepted, as the designer's express
 * order widget has always asked.
 *
 * @param bool $card_brands
 * @param bool $keys        false asks for the switches alone
 * @return array method => bool
 */
function pg_payment_builtin_switches($card_brands = false, $keys = true)
{
    $switches = array();

    foreach (pg_payment_builtin_methods() as $method) {
        $switches[$method] = pg_payment_builtin_offered($method, null, $keys);
    }

    if ($switches['Credit/Debit Card'] && $card_brands) {
        $switches['Credit/Debit Card'] = (pg_payment_card_brands_accepted(pg_payment_card_brand_config()) !== array());
    }

    return $switches;
}

/**
 * The payment methods an order is offered, from the store's config and the
 * redirect drivers offered: switched on with their keys stored
 * (pg_payment_checkout_methods_decide(), pg_payment_builtin_offered(),
 * pg_payment_driver_offered()).
 *
 * @param array $order recurring (bool, default false), offline_allowed (bool,
 *                     default true), card_brands (bool, default false: see
 *                     pg_payment_builtin_switches()), returned (bool, default
 *                     false: a visitor back from the service, for whom the
 *                     built-in methods go by their switches alone), order
 *                     (the orders row the methods must take; default the
 *                     visitor's incomplete order)
 * @return array methods
 */
function pg_payment_checkout_methods($order = array())
{
    return pg_payment_order_currency_methods(pg_payment_checkout_methods_decide(
        pg_payment_builtin_switches(!empty($order['card_brands']), empty($order['returned'])),
        array_keys(pg_payment_checkout_driver_keys()),
        !empty($order['recurring']),
        !array_key_exists('offline_allowed', $order) || !empty($order['offline_allowed'])
    ), $order['order'] ?? null);
}

/**
 * Whether a payment method can be offered to an order in a currency: every
 * method for an order in the base currency; for another (a market's order,
 * orders.charged_currency) Offline Payment, which charges nothing here, and
 * a method whose driver charges the order's own currency (the
 * 'order_currency' capability). A legacy gateway's card and a driver without
 * it charge in the base currency only. A driver that names its currencies
 * (pg_payment_driver_currencies()) is offered only in one of them. Pure.
 *
 * @param string     $method       a checkout method (pg_payment_method_values())
 * @param bool       $driver_takes the method's driver has 'order_currency'
 * @param string     $currency     the currency the order is kept in
 * @param string     $base         BASE_CURRENCY_CODE
 * @param array|null $currencies   the driver's own list; null for any
 * @return bool
 */
function pg_payment_method_takes_currency_decide($method, $driver_takes, $currency, $base, $currencies = null)
{
    $currency = pg_order_currency_code($currency);

    if (($currency === '') || ($currency === pg_order_currency_code($base))) {
        return true;
    }

    if ((string) $method === 'Offline Payment') {
        return true;
    }

    return (bool) $driver_takes && (($currencies === null) || in_array($currency, (array) $currencies, true));
}

/**
 * Whether a payment method can be offered to an order: its currency
 * (pg_payment_method_takes_currency_decide()).
 *
 * @param string     $method
 * @param array|null $order the orders row (charged_currency); null for the
 *                          visitor's incomplete order
 * @return bool
 */
function pg_payment_method_takes_order($method, $order = null)
{
    $base = defined('BASE_CURRENCY_CODE') ? (string) BASE_CURRENCY_CODE : '';

    if ($order === null) {
        $order = pg_payment_session_order_currency();
    }

    $currency = pg_order_amount_currency(is_array($order) ? $order : array(), $base);

    if ($currency === pg_order_currency_code($base)) {
        return true;
    }

    $key = ((string) $method === 'Offline Payment') ? '' : pg_payment_order_driver((string) $method);

    $takes = ($key !== '') && pg_payment_can($key, 'order_currency');

    return pg_payment_method_takes_currency_decide($method, $takes, $currency, $base, $takes ? pg_payment_driver_currencies($key) : null);
}

/**
 * The charged currency of the visitor's incomplete order, read each time:
 * the cart's market can change it within a request (pg_market_cart_sync());
 * '' when there is none or it is in the base currency.
 *
 * @return array charged_currency
 */
function pg_payment_session_order_currency()
{
    $order_id = (isset($_SESSION['ecommerce']['order_id']) && is_scalar($_SESSION['ecommerce']['order_id'])) ? (int) $_SESSION['ecommerce']['order_id'] : 0;

    if (($order_id <= 0) || !pg_order_charged_ready()) {
        return array('charged_currency' => '');
    }

    return array('charged_currency' => (string) db_value("SELECT charged_currency FROM orders WHERE id = '" . $order_id . "'"));
}

/**
 * The methods of a list an order can be charged in
 * (pg_payment_method_takes_order()), in their order.
 *
 * @param array      $methods
 * @param array|null $order the orders row (charged_currency); null for the
 *                          visitor's incomplete order
 * @return array
 */
function pg_payment_order_currency_methods($methods, $order = null)
{
    $order = $order ?? pg_payment_session_order_currency();

    return array_values(array_filter((array) $methods, function ($method) use ($order) {
        return pg_payment_method_takes_order((string) $method, $order);
    }));
}

/**
 * The redirect drivers' methods an order is offered, for the classic
 * checkout pages that draw the built-in methods each in its own markup:
 * none for an order with a recurring line.
 *
 * @param bool $recurring
 * @return array method => label
 */
function pg_payment_checkout_driver_methods($recurring)
{
    $methods = array();

    foreach (pg_payment_order_currency_methods(pg_payment_checkout_methods_decide(array(), array_keys(pg_payment_checkout_driver_keys()), (bool) $recurring, false)) as $method) {
        $methods[$method] = pg_payment_method_label($method);
    }

    return $methods;
}

/**
 * A redirect driver's method on a checkout page that has a layout file of its
 * own, the starter site's five among them: a heading when it is the order's
 * only method (the page posts that one in a hidden field), a radio beside
 * others.
 *
 * @param string $method the value the form posts
 * @param string $label
 * @param int    $number_of_payment_methods
 * @param bool   $boxed the radio in the starter theme's own drawn box, else the plain label
 * @return string HTML
 */
function pg_payment_checkout_row_html($method, $label, $number_of_payment_methods, $boxed)
{
    $label = h((string) $label);
    $heading = $boxed ? '<h5 class="mb8">' . $label . '</h5>' : '<h3>' . $label . '</h3>';

    if ((int) $number_of_payment_methods === 1) {
        return $heading;
    }

    $radio = '<input type="radio" name="payment_method" value="' . h((string) $method) . '">';

    if ($boxed) {
        return '<div class="radio"><div class="radio-option"><div class="inner"></div>' . $radio . '<span>' . $heading . '</span></div></div>';
    }

    return '<div class="radio"><label>' . $radio . ' ' . $label . '</label></div>';
}


/**
 * What the purchase button says while a method that goes on at its service
 * is chosen: the methods the checkout pages have words for.
 *
 * @return array method => label
 */
function pg_payment_button_labels()
{
    return array(
        'PayPal Express Checkout' => lang('Continue to PayPal'),
        'Pay With Iyzico'         => lang('Continue to iyzico'),
    );
}

/**
 * The script that names those methods on the purchase buttons of a designed
 * checkout form, and gives each button its own words back when another method
 * is chosen. Printed after the form's buttons. The classic pages
 * have software.init_payment_method() (frontend.src.js) for it.
 *
 * @param array  $offered the methods the form offers
 * @param string $form_id the form's id
 * @return string '' when none of them has a label
 */
function pg_payment_button_script($offered, $form_id)
{
    $labels = array_intersect_key(pg_payment_button_labels(), array_flip(array_map('strval', (array) $offered)));

    if (!$labels) {
        return '';
    }

    return '<script>(function () {
    var form = document.getElementById(' . json_encode((string) $form_id, JSON_HEX_TAG | JSON_HEX_AMP) . ');
    var labels = ' . json_encode($labels, JSON_HEX_TAG | JSON_HEX_AMP) . ';
    if (!form) return;
    function name() {
        var picked = form.querySelector("input[type=radio][name=payment_method]:checked:not(:disabled), input[type=hidden][name=payment_method]:not(:disabled)");
        var label = picked && Object.prototype.hasOwnProperty.call(labels, picked.value) ? labels[picked.value] : "";
        form.querySelectorAll("[name=submit_purchase_now]").forEach(function (button) {
            var key = button.tagName === "INPUT" ? "value" : "innerHTML";
            if (label) {
                if (button.pgOwnLabel === undefined) button.pgOwnLabel = button[key];
                button[key === "value" ? key : "textContent"] = label;
            } else if (button.pgOwnLabel !== undefined) {
                button[key] = button.pgOwnLabel;
                delete button.pgOwnLabel;
            }
        });
    }
    form.addEventListener("change", function (e) {
        if (e.target && e.target.name === "payment_method") name();
    });
    window.addEventListener("pageshow", name);
    name();
})();</script>';
}


/* ---------------------------------------------------------------------------
   Checkout (submit_order.php)
   --------------------------------------------------------------------------- */

/**
 * The value of the mode parameter that brings the visitor back from a
 * driver's 3-D Secure or hosted page. The shipped drivers keep the addresses
 * submit_order.php and order_preview.php already treat as a return.
 *
 * @param string $key
 * @return string '' for a driver that has none
 */
function pg_payment_return_mode($key)
{
    $modes = pg_payment_return_modes();

    return (is_string($key) && isset($modes[$key])) ? $modes[$key] : '';
}

/**
 * Every driver's return mode, key => mode. A shipped driver keeps the
 * address it has always come back to; one added later comes back to
 * '<key>_return', but only when it defines complete(): a return mode skips
 * the form token and the field checks, and a driver that cannot finish the
 * return would leave the order to the legacy gateway code.
 *
 * @return array
 */
function pg_payment_return_modes()
{
    $modes = array(
        'iyzico'          => 'iyzipay_threedsecure_return',
        'pay_with_iyzico' => 'pay_with_iyzico_return',
    );

    foreach (pg_payment_drivers() as $key => $definition) {
        if (!isset($modes[$key]) && pg_payment_can($key, 'complete')) {
            $modes[$key] = $key . '_return';
        }
    }

    return $modes;
}

/**
 * Whether a request's mode parameter brings the visitor back from a payment
 * service: PayPal Express Checkout (the legacy code) or a driver. The
 * checkout screens treat these alike: the request is the service's, so it
 * carries no form token and no form fields, and it finishes the order the
 * visitor already submitted.
 *
 * @param mixed $mode The request's mode; anything but text is no return mode
 * @return bool
 */
function pg_payment_is_return_mode($mode)
{
    // A mode sent as a list (?mode[]=x) is no return mode.
    $mode = is_scalar($mode) ? (string) $mode : '';

    return ($mode !== '') && (($mode === 'paypal_express_checkout_return') || in_array($mode, pg_payment_return_modes(), true));
}

/**
 * The payment method a return mode belongs to: the card method for a card
 * driver, the driver's own method for a redirect driver.
 *
 * @param string $mode
 * @return string '' for a mode no driver returns to
 */
function pg_payment_return_method($mode)
{
    $key = array_search((string) $mode, pg_payment_return_modes(), true);
    $definition = ($key === false) ? null : pg_payment_driver($key);

    return ($definition === null) ? '' : $definition['method'];
}

/**
 * The order a driver's return was started for: the order id the driver kept
 * in its session state when it sent the visitor away (Stripe, PayPal
 * Checkout). Pure.
 *
 * @param mixed $mode   the request's mode parameter
 * @param mixed $states $_SESSION['ecommerce']['payment_state'], key => state
 * @return int 0 when the mode is no driver's return or its state names no order
 */
function pg_payment_return_state_order_id($mode, $states)
{
    $key = is_scalar($mode) ? array_search((string) $mode, pg_payment_return_modes(), true) : false;

    if (($key === false) || !is_array($states) || !isset($states[$key]) || !is_array($states[$key])) {
        return 0;
    }

    $order_id = isset($states[$key]['order_id']) && is_scalar($states[$key]['order_id']) ? (string) $states[$key]['order_id'] : '';

    return (preg_match('/^[1-9][0-9]{0,18}$/', $order_id) === 1) ? (int) $order_id : 0;
}

/**
 * Whether a payment return leads straight to the receipt: the service's own
 * message completed the order the return was started for, so init.php has
 * already let go of it and the session holds no order or another one. Pure.
 *
 * @param int    $state_order_id   pg_payment_return_state_order_id()
 * @param int    $session_order_id $_SESSION['ecommerce']['order_id'], 0 for none
 * @param string $status           that order's status, '' when there is none
 * @return bool
 */
function pg_payment_return_shows_receipt($state_order_id, $session_order_id, $status)
{
    return ((int) $state_order_id > 0)
        && ((int) $session_order_id !== (int) $state_order_id)
        && in_array((string) $status, array('complete', 'exported'), true);
}

/**
 * Whether a request that names a driver's return mode is the return of a
 * payment this visit started for this order. What a driver keeps in the
 * session when it sends the visitor away names the order. iyzico's 3-D Secure
 * keeps a row of its own instead (iyzipay_3ds_state), found by the
 * conversation id the bank posts back, so a second page opened for the same
 * order still returns after the first one ended the session's wait. PayPal
 * Express Checkout is no driver: pg_payment_express_return_started().
 *
 * @param mixed         $mode      the request's mode parameter
 * @param mixed         $ecommerce $_SESSION['ecommerce']
 * @param mixed         $posted    $_POST
 * @param callable|null $find      reads the 3-D Secure row of a conversation
 *                                 id; null for pg_payment_iyzico_threeds_find()
 * @return bool
 */
function pg_payment_return_started($mode, $ecommerce, $posted, $find = null)
{
    $key = is_scalar($mode) ? array_search((string) $mode, pg_payment_return_modes(), true) : false;
    $order_id = (is_array($ecommerce) && isset($ecommerce['order_id']) && is_scalar($ecommerce['order_id'])) ? (int) $ecommerce['order_id'] : 0;

    if (($key === false) || ($order_id <= 0) || !pg_payment_load($key)) {
        return false;
    }

    if ($key === 'iyzico') {
        $conversation_id = (is_array($posted) && isset($posted['conversationId']) && is_scalar($posted['conversationId'])) ? (string) $posted['conversationId'] : '';
        $row = ($conversation_id !== '') ? call_user_func(($find === null) ? 'pg_payment_iyzico_threeds_find' : $find, $conversation_id) : null;

        return is_array($row) && ((int) $row['order_id'] === $order_id);
    }

    $states = (isset($ecommerce['payment_state']) && is_array($ecommerce['payment_state'])) ? $ecommerce['payment_state'] : array();

    // A payment started before the update to this release.
    if (($key === 'pay_with_iyzico') && empty($states[$key])) {
        require_once(PG_FUNCTIONS_DIR . '/includes/payments/iyzico.php');
        $states[$key] = pg_payment_pay_with_iyzico_earlier_state($ecommerce);
    }

    return pg_payment_return_state_order_id($mode, $states) === $order_id;
}

/**
 * What the session keeps for the visitor's return from a driver: the driver's
 * own state, which names the order when the visitor is sent away. Pure.
 *
 * @param array  $answer      pg_payment_answer()
 * @param string $return_mode pg_payment_return_mode()
 * @param int    $order_id
 * @return array array() when no return is waited for
 */
function pg_payment_return_state($answer, $return_mode, $order_id)
{
    $state = $answer['state'];

    if (($answer['status'] === 'redirect') && $answer['success'] && ((string) $return_mode !== '')) {
        $state += array('order_id' => (int) $order_id);
    }

    return $state;
}

/**
 * What the session keeps of the PayPal Express payments started for an order:
 * its last five tokens, so that a payment opened in two tabs returns from
 * either. Another order starts its own list. Pure.
 *
 * @param mixed $kept     $_SESSION['ecommerce']['paypal_express']
 * @param int   $order_id
 * @param mixed $token    the TOKEN of PayPal's answer
 * @return mixed array order_id, tokens; $kept as it was without a token
 */
function pg_payment_express_kept($kept, $order_id, $token)
{
    if (!is_string($token) || ($token === '')) {
        return $kept;
    }

    $tokens = (is_array($kept) && isset($kept['order_id'], $kept['tokens']) && is_array($kept['tokens']) && ((int) $kept['order_id'] === (int) $order_id))
        ? array_diff($kept['tokens'], array($token)) : array();
    $tokens[] = $token;

    return array('order_id' => (int) $order_id, 'tokens' => array_slice(array_values($tokens), -5));
}

/**
 * Whether a PayPal Express return is the return of a payment this visit
 * started for this order: its token is one the session kept for the order.
 * PayPal is only ever asked about an amount due today, so with nothing due no
 * return is waited for. A visit with nothing kept at all left for PayPal
 * before the shop updated to this release: its token goes on to PayPal, which
 * answers for it, because an amount is due. Pure.
 *
 * @param mixed $ecommerce $_SESSION['ecommerce']
 * @param mixed $token     the request's token parameter
 * @param bool  $due       whether the order has an amount due today
 * @return bool
 */
function pg_payment_express_return_started($ecommerce, $token, $due)
{
    $order_id = (is_array($ecommerce) && isset($ecommerce['order_id']) && is_scalar($ecommerce['order_id'])) ? (int) $ecommerce['order_id'] : 0;

    if (!$due || ($order_id <= 0) || !is_string($token) || ($token === '')) {
        return false;
    }

    if (!isset($ecommerce['paypal_express'])) {
        return true;
    }

    $kept = $ecommerce['paypal_express'];

    return is_array($kept) && isset($kept['order_id'], $kept['tokens']) && is_array($kept['tokens'])
        && ((int) $kept['order_id'] === $order_id) && in_array($token, $kept['tokens'], true);
}

/**
 * Whether an order's lines or its shipping can leave an amount due today: a
 * priced line that is charged when the order is placed
 * (pg_order_line_charged_today()), or a shipping cost. Discounts and gift
 * cards are not looked at; submit_order() asks again with its total. Pure.
 *
 * @param array  $lines         price, recurring, recurring_start_date, start
 * @param int    $shipping
 * @param string $today         Y-m-d
 * @param bool   $clearcommerce the gateway charges recurring lines itself
 * @return bool
 */
function pg_payment_express_lines_due($lines, $shipping, $today, $clearcommerce)
{
    foreach ((array) $lines as $line) {
        if (((int) $line['price'] > 0) && pg_order_line_charged_today($line['recurring'], $line['recurring_start_date'], $line['start'], $today, $clearcommerce)) {
            return true;
        }
    }

    return (int) $shipping > 0;
}

/**
 * pg_payment_express_lines_due() of a stored order.
 *
 * @param int $order_id
 * @return bool
 */
function pg_payment_express_order_due($order_id)
{
    $lines = db_items(
        "SELECT order_items.price, order_items.recurring_start_date, products.recurring, products.start
        FROM order_items
        LEFT JOIN products ON products.id = order_items.product_id
        WHERE order_items.order_id = '" . (int) $order_id . "'" . pg_order_item_active_sql());

    return pg_payment_express_lines_due(
        $lines,
        (int) db_value("SELECT SUM(shipping_cost) FROM ship_tos WHERE order_id = '" . (int) $order_id . "'"),
        date('Y-m-d'),
        (ECOMMERCE_CREDIT_DEBIT_CARD == true) && (ECOMMERCE_PAYMENT_GATEWAY == 'ClearCommerce')
    );
}

/**
 * Sends a request that is no return of a payment this visit started for this
 * order (pg_payment_return_started(), pg_payment_express_return_started())
 * back to the checkout, and ends it. A started payment's return and any other
 * request go on.
 *
 * @param string    $type_value order_preview or express_order
 * @param mixed     $mode       the request's mode parameter
 * @param bool|null $due        whether an amount is due today, once the total
 *                              is known; null before that. Asked of PayPal
 *                              Express Checkout only
 * @return void
 */
function pg_payment_return_gate($type_value, $mode, $due = null)
{
    if (!pg_payment_is_return_mode($mode)) {
        return;
    }

    pg_payment_return_hold($type_value, $mode);

    $express = ((string) $mode === 'paypal_express_checkout_return');
    $started = $express
        ? pg_payment_express_return_started($_SESSION['ecommerce'] ?? null, $_GET['token'] ?? '',
            ($due === null) ? pg_payment_express_order_due((int) ($_SESSION['ecommerce']['order_id'] ?? 0)) : $due)
        : pg_payment_return_started($mode, $_SESSION['ecommerce'] ?? null, $_POST);

    if ($started) {
        return;
    }

    // The same return once more, after it completed the order: its receipt.
    $completed_id = (int) ($_SESSION['ecommerce']['completed_order_id'] ?? 0);

    if (((int) ($_SESSION['ecommerce']['order_id'] ?? 0) === 0) && ($completed_id > 0)
        && in_array((string) db_value("SELECT status FROM orders WHERE id = '" . $completed_id . "'"), array('complete', 'exported'), true)) {
        pg_payment_return_to_receipt($type_value, $completed_id);
    }

    log_activity(pg_log_lang(array('string' => 'A return from {var:1} was not taken: this visit started no payment there for its order.', 'vars' => array($express ? 'PayPal Express Checkout' : pg_payment_log_name(array_search((string) $mode, pg_payment_return_modes(), true))))));

    include_once(PG_FUNCTIONS_DIR . '/liveform.class.php');
    $liveform = new liveform($type_value);
    $liveform->mark_error('payment_gateway', h(lang('The payment could not be verified. Please try again.')));

    // The designer's page hands its own id over in the posted values.
    $page_id = $_GET['page_id'] ?? ($_POST['page_id'] ?? '');

    header('Location: ' . URL_SCHEME . HOSTNAME . PATH . encode_url_path((string) get_page_name(is_scalar($page_id) ? (int) $page_id : 0)));
    exit();
}

/**
 * Leads the visitor to a completed order's receipt and ends the request.
 *
 * @param string $type_value order_preview or express_order
 * @param int    $order_id
 * @return void
 */
function pg_payment_return_to_receipt($type_value, $order_id)
{
    $_SESSION['ecommerce']['completed_order_id'] = $order_id;

    include_once(PG_FUNCTIONS_DIR . '/liveform.class.php');
    $liveform = new liveform($type_value);
    $liveform->remove_form();

    $page_id = (isset($_GET['page_id']) && is_string($_GET['page_id'])) ? $_GET['page_id'] : '';
    $page = mysqli_fetch_assoc(db_q(pg_order_checkout_page_sql($type_value), array(pg_checkout_page_serves($type_value, $page_id) ? $page_id : '')));

    header('Location: ' . pg_order_next_page_url($page_id, is_array($page) ? $page['next_page_id'] : 0, $order_id));
    exit();
}

/**
 * Leads a payment return to the receipt when the service's message completed
 * the order first (pg_payment_return_shows_receipt()), and ends the request.
 * Without it a new, empty order was opened and checked out: the visitor who
 * had paid saw an error and an empty cart in place of the receipt. Any other
 * return goes on only through pg_payment_return_gate(), and the checkout then
 * finishes it.
 *
 * @param string $type_value order_preview or express_order
 * @param mixed  $mode       the request's mode parameter
 * @return void
 */
function pg_payment_return_receipt($type_value, $mode)
{
    pg_payment_return_hold($type_value, $mode);

    $states = $_SESSION['ecommerce']['payment_state'] ?? array();
    $order_id = pg_payment_return_state_order_id($mode, $states);
    $status = ($order_id > 0) ? (string) db_value("SELECT status FROM orders WHERE id = '" . $order_id . "'") : '';

    if (!pg_payment_return_shows_receipt($order_id, (int) ($_SESSION['ecommerce']['order_id'] ?? 0), $status)) {
        // With the shop off and no order to finish, the caller refuses
        // (pg_shop_off_refuse_return()).
        if (!pg_shop_off() || !empty($_SESSION['ecommerce']['order_id'])) {
            pg_payment_return_gate($type_value, $mode);
        }

        return;
    }

    $key = array_search((string) $mode, pg_payment_return_modes(), true);
    unset($_SESSION['ecommerce']['payment_state'][$key]);

    log_activity(pg_log_lang(array('string' => 'The visitor came back from {var:1} after its message had completed order #{var:2}: the receipt was shown.', 'vars' => array(pg_payment_log_name($key), $order_id))));

    pg_payment_return_to_receipt($type_value, $order_id);
}

/**
 * The card driver of the Payment Gateway value when the card is typed into
 * the service's own fields (the 'hosted_fields' capability): the checkout
 * then draws no card inputs and posts the service's token instead.
 *
 * @param string|null $gateway null for the store's own
 * @return string driver key, '' when the card inputs are the site's
 */
function pg_payment_hosted_card_driver($gateway = null)
{
    $key = pg_payment_order_driver('Credit/Debit Card', $gateway);

    return (($key !== '') && pg_payment_can($key, 'hosted_fields') && pg_payment_can($key, 'prepare')) ? $key : '';
}

/**
 * The browser part of a driver whose card is typed into the service's own
 * fields: the box assets/js/payment_hosted.js mounts the fields in, built
 * from what prepare() answered, the token input it fills on submit, the
 * service's script and the site's. The service's script is loaded only from
 * a host the driver lists for the site's security policy; a failed prepare()
 * or a script from anywhere else gives a notice instead. The box follows the
 * form's payment_method choice (the card method) wherever it is printed.
 *
 * @param string     $driver     the driver key
 * @param array      $prepare    pg_payment_answer() of prepare()
 * @param array|null $definition the driver's definition; null reads it
 * @param string     $choice     HTML drawn above the service's fields (the
 *                               checkout's BLIK choice); '' for none
 * @return string HTML
 */
function pg_payment_box($driver, $prepare, $definition = null, $choice = '')
{
    $unavailable = lang('Card payments are not available right now. Please choose another payment method.');
    $definition = is_array($definition) ? $definition : pg_payment_driver((string) $driver);
    $client = (is_array($prepare) && isset($prepare['client']) && is_array($prepare['client'])) ? $prepare['client'] : array();
    $script = (isset($client['script']) && is_string($client['script'])) ? $client['script'] : '';
    $script_host = (preg_match('#^(https://[^/\s]+)/#', $script, $script_match) === 1) ? $script_match[1] : '';
    $script_allowed = ($script_host !== '') && isset($definition['csp']['script-src']) && in_array($script_host, (array) $definition['csp']['script-src'], true);

    if (empty($prepare['success']) || !$script_allowed) {
        return '<div class="alert alert-warning small mb-3" role="alert">' . h($unavailable) . '</div>';
    }

    $config = array(
        'driver'   => (string) $driver,
        'client'   => $client,
        'messages' => array(
            'unavailable' => $unavailable,
            'invalid'     => lang('The card details could not be read. Please check them and try again.'),
            'code'        => lang('Please enter the six-digit BLIK code from your bank\'s app.'),
        ),
    );

    return '<div class="pg-eo-hosted-card mb-3" data-pg-payment-hosted="' . h(json_encode($config, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT)) . '">'
         .   $choice
         .   '<div class="pg-eo-hosted-card-element"></div>'
         .   '<div class="small text-danger mt-2 pg-eo-hosted-card-error" role="alert" aria-live="polite"></div>'
         . '</div>'
         . '<input type="hidden" name="payment_token" value="">'
         . '<script src="' . h($script) . '"></script>'
         . pg_js_bundle_tags('assets/js/payment_hosted.min.js', false);
}

/**
 * A posted value that must never reach the session or a log (a BLIK code):
 * the first call takes it out of the request, so the form's copy kept in the
 * session (liveform::add_fields_to_session() reads $_REQUEST) does not have
 * it; every call answers what was taken.
 *
 * @param string $name the field's name
 * @return string '' when it was not posted
 */
function pg_payment_posted_secret($name)
{
    static $taken = array();

    if (!array_key_exists($name, $taken)) {
        $taken[$name] = (isset($_POST[$name]) && is_string($_POST[$name])) ? $_POST[$name] : '';
        unset($_POST[$name], $_REQUEST[$name]);
    }

    return $taken[$name];
}

/**
 * Whether an order has a recurring line with a price, as submit_order.php
 * decides it before the payment: the card is then kept for the renewals, and
 * the hosted card fields must be built saying so.
 *
 * @param int $order_id
 * @return bool
 */
function pg_payment_order_recurring($order_id)
{
    if ((int) $order_id <= 0) {
        return false;
    }

    return (bool) db_value("SELECT 1
        FROM order_items
        LEFT JOIN products ON order_items.product_id = products.id
        WHERE (order_items.order_id = '" . e((int) $order_id) . "') AND (products.recurring = '1') AND (order_items.price > 0)" . pg_order_item_active_sql() . "
        LIMIT 1");
}

/**
 * The sources the site's built-in Content-Security-Policy adds for the
 * payment drivers whose pages load from their service: the card gateway's
 * driver while the store takes cards, and each redirect driver that frames
 * its service's page (PayTR) while the store is on and the driver is
 * switched on. Asked with the config row's values, because the policy header
 * is sent before the config constants are defined.
 *
 * @param string $gateway  config.ecommerce_payment_gateway
 * @param bool   $card_on  the store is on and takes the Credit/Debit Card method
 * @param bool   $store_on the store is on
 * @return array directive => hosts
 */
function pg_payment_csp_sources($gateway, $card_on, $store_on = false)
{
    $lists = array();
    $key = $card_on ? pg_payment_driver_for_gateway((string) $gateway) : '';
    $definition = ($key !== '') ? pg_payment_driver($key) : null;

    if ($definition !== null) {
        $lists[] = $definition['csp'];
    }

    if ($store_on) {
        foreach (pg_payment_drivers() as $redirect_key => $redirect) {
            if (($redirect['kind'] === 'redirect') && ($redirect['csp'] !== array()) && pg_payment_redirect_switched_on($redirect_key)) {
                $lists[] = $redirect['csp'];
            }
        }
    }

    return pg_payment_csp_merge($lists);
}

/**
 * Several drivers' sources as one: each directive's hosts in order, once.
 * Pure.
 *
 * @param array $lists directive => hosts, one per driver
 * @return array directive => hosts
 */
function pg_payment_csp_merge($lists)
{
    $merged = array();

    foreach ((array) $lists as $list) {
        foreach ((array) $list as $directive => $hosts) {
            foreach ((array) $hosts as $host) {
                if (!isset($merged[$directive]) || !in_array($host, $merged[$directive], true)) {
                    $merged[$directive][] = $host;
                }
            }
        }
    }

    return $merged;
}

/**
 * Whether a redirect driver's switch is on, read on its own: the policy
 * header is sent before the site's key is known, so the sealed settings are
 * not opened for it. A driver on config columns has no connect_apps switch.
 *
 * @param string $key
 * @return bool
 */
function pg_payment_redirect_switched_on($key)
{
    $definition = pg_payment_driver($key);

    if (($definition === null) || ($definition['settings'] !== 'connect')
        || !function_exists('pg_connect_schema_ready') || !pg_connect_schema_ready()) {
        return false;
    }

    $row = db_item("SELECT enabled FROM connect_apps WHERE provider = '" . e(pg_payment_settings_key($key)) . "'");

    return is_array($row) && ((int) $row['enabled'] === 1);
}

/**
 * The driver that takes the payment of a checkout request.
 *
 * The card method goes to the driver of the Payment Gateway value, any other
 * method to the driver of that method. A return its driver does not finish
 * (no complete()) is finished by the code in submit_order.php that has always
 * handled that return. A driver that is registered but cannot be loaded is
 * still the answer, so the payment is refused rather than taken by no one.
 * A return belongs to the driver its mode names: with $started, which says
 * that this visit started that driver's payment for this order, whatever
 * gateway the store has chosen meanwhile.
 *
 * @param string $method  the posted payment method
 * @param string $gateway ECOMMERCE_PAYMENT_GATEWAY
 * @param string $mode    the request's mode parameter
 * @param bool   $started pg_payment_return_started()
 * @return string driver key, '' when submit_order.php's gateway code takes it
 */
function pg_payment_checkout_driver($method, $gateway, $mode, $started = false)
{
    $key = ($started && ((string) $mode !== '')) ? (string) array_search((string) $mode, pg_payment_return_modes(), true) : '';

    if ($key === '') {
        $key = pg_payment_order_driver((string) $method, (string) $gateway);
    }

    if (($key === '') && ((string) $gateway === '') && ((string) $mode !== '')) {
        $key = (string) array_search((string) $mode, pg_payment_return_modes(), true);
    }

    if ($key === '') {
        return '';
    }

    if (((string) $mode !== '') && ((string) $mode === pg_payment_return_mode($key)) && pg_payment_load($key) && !pg_payment_can($key, 'complete')) {
        return '';
    }

    return $key;
}

/**
 * The site log's line that staff acting as the customer sent an order to be
 * paid: log_activity() adds who they are. A payment service's message that
 * completes the order later has no session, so its own line names nobody.
 * Nothing is written in a buyer's own session.
 *
 * @param string $reference_code orders.reference_code, which the order's
 *                               screen shows; an unpaid order has no number
 * @return void
 */
function pg_order_sent_to_pay_log($reference_code)
{
    if (pg_consent_staff_session($_SESSION['software'] ?? null)) {
        log_activity(pg_log_lang(array('string' => 'Order was sent to the payment page (reference code: {var:1}).', 'vars' => array((string) $reference_code))));
    }
}

/**
 * What an incomplete order keeps of a payment a driver started and the
 * service finishes after a redirect (Stripe's 3-D Secure page): the
 * service's payment id and the total it was started for. A message the
 * service sends on its own (payment_callback.php) is matched against them
 * when the visitor never comes back. Completing the order writes both again.
 *
 * @param array     $answer pg_payment_answer() of authorize()
 * @param int|float $total  hundredths: the amount authorize() was given
 * @return array|null transaction_id, total (hundredths); null when the
 *                    answer is no redirect or names no payment
 */
function pg_payment_started_order_values($answer, $total)
{
    if (empty($answer['success']) || (($answer['status'] ?? '') !== 'redirect')) {
        return null;
    }

    $transaction_id = isset($answer['transaction_id']) ? (string) $answer['transaction_id'] : '';

    if ($transaction_id === '') {
        return null;
    }

    return array('transaction_id' => $transaction_id, 'total' => (int) round((float) $total));
}

/**
 * What an order records from a payment a driver took, in the variables the
 * gateway code has always set: the amount above the order total is the
 * instalment charge.
 *
 * @param array $answer pg_payment_answer() of authorize() or complete()
 * @param int   $total  hundredths: the order total before any instalment charge
 * @return array total, installment_charge, total_without_installment_charge
 *               (0 when there is no charge), payment_installment (1 or more)
 */
function pg_payment_checkout_totals($answer, $total)
{
    $total = (int) $total;
    $amount = (isset($answer['amount']) && is_int($answer['amount'])) ? $answer['amount'] : $total;
    $charge = ($amount > $total) ? $amount - $total : 0;
    $installments = (isset($answer['installments']) && is_int($answer['installments'])) ? $answer['installments'] : 0;

    return array(
        'total'                            => $total + $charge,
        'installment_charge'               => $charge,
        'total_without_installment_charge' => ($charge > 0) ? $total : 0,
        'payment_installment'              => ($installments > 1) ? $installments : 1,
    );
}

/**
 * What an incomplete order records from a payment a service's message
 * confirms: the order's total, or more by an installment difference the
 * customer paid (a payment in two or more installments), recorded as the
 * checkout records iyzico's (pg_payment_checkout_totals()). Any other amount
 * is not the order's payment. Pure.
 *
 * @param mixed $amount       hundredths the service took
 * @param mixed $installments the number of installments, 0 when not known
 * @param mixed $total        hundredths: orders.total when the visitor was
 *                            sent to pay
 * @return array|null total, installment_charges, payment_installment; null
 *                    for an amount below the total, or above it without
 *                    installments
 */
function pg_payment_paid_totals($amount, $installments, $total)
{
    if (!is_int($amount) || !is_numeric($total)) {
        return null;
    }

    $total = (int) round((float) $total);
    $installments = is_int($installments) ? $installments : 0;

    if (($amount < $total) || (($amount > $total) && ($installments < 2))) {
        return null;
    }

    $totals = pg_payment_checkout_totals(array('amount' => $amount, 'installments' => $installments), $total);

    return array(
        'total'               => $totals['total'],
        'installment_charges' => $totals['installment_charge'],
        'payment_installment' => $totals['payment_installment'],
    );
}

/**
 * What an order records from an iyzico 3-D Secure payment the bank confirmed:
 * the totals of the iyzipay_3ds_state row written when the payment started
 * (pg_payment_iyzico_threeds_keep()), whose instalment charge is the one the
 * card was charged (pg_order_installment_charge() may have lowered iyzico's
 * quote). A new quote on the return would be another figure.
 *
 * @param array $state iyzipay_3ds_state row: base_total_cents (the total
 *                     before the instalment charge), installment_charge_cents
 * @return array total, installment_charge, total_without_installment_charge
 *               (0 when there is no charge), in the variables
 *               pg_payment_checkout_totals() fills
 */
function pg_payment_threeds_state_totals($state)
{
    $total = (int) ($state['base_total_cents'] ?? 0);
    $charge = max(0, (int) ($state['installment_charge_cents'] ?? 0));

    return array(
        'total'                            => $total + $charge,
        'installment_charge'               => $charge,
        'total_without_installment_charge' => ($charge > 0) ? $total : 0,
    );
}

/**
 * The order's delivery address when it has exactly one and something to
 * ship, for a service that asks for the address the goods go to.
 *
 * @param int $order_id
 * @return array|null first_name, last_name, address_1, address_2, city,
 *                    state, zip_code, country
 */
function pg_payment_order_ship_to($order_id)
{
    $order_id = (int) $order_id;

    $shippable = db_value(
        "SELECT COUNT(*) FROM order_items
        LEFT JOIN products ON products.id = order_items.product_id
        WHERE (order_items.order_id = '" . $order_id . "') AND (products.shippable = '1')" . pg_order_item_active_sql());

    if ((int) $shippable <= 0) {
        return null;
    }

    $recipients = db_items(
        "SELECT first_name, last_name, address_1, address_2, city, state, zip_code, country
        FROM ship_tos
        WHERE order_id = '" . $order_id . "'");

    return (is_array($recipients) && (count($recipients) === 1)) ? $recipients[0] : null;
}


/**
 * What the staff are told about a checkout payment whose answer does not say
 * whether the money was taken: the driver's own log line, the last one, as
 * lines about an earlier payment stand before it. A driver that wrote none
 * (an exception inside it) gets a sentence with the service and the order;
 * the exception's text is left out, as it can hold what was sent. Pure.
 *
 * @param string $key      driver key
 * @param int    $order_id
 * @param array  $answer   pg_payment_call() of authorize() or complete()
 * @return string '' when the answer is clear
 */
function pg_payment_unclear_line($key, $order_id, $answer)
{
    // raw.alert was told by whoever asked (pg_payment_earlier()).
    if (!empty($answer['success']) || empty($answer['unclear']) || !empty($answer['raw']['alert'])) {
        return '';
    }

    $log = (isset($answer['log']) && is_array($answer['log'])) ? $answer['log'] : array();
    $line = trim((string) end($log));

    if ($line !== '') {
        return $line;
    }

    return pg_log_lang(array(
        'string' => 'The payment of order #{var:1} got no clear answer from {var:2}: the money may have been taken. Look for the payment on {var:2}\'s own screen before the customer pays again.',
        'vars'   => array((int) $order_id, pg_payment_log_name($key)),
    ));
}

/**
 * Whether a charge of the bundled Stripe library (Stripe (classic)) that ended
 * in an exception may have been taken all the same: cURL lost the answer after
 * the request could have left, Stripe answered with a server error, or its
 * answer cannot be read. That library sends no idempotency key, so a second
 * charge would be taken beside the first. Pure.
 *
 * @param Throwable $exception
 * @return bool
 */
function pg_payment_stripe_classic_unclear($exception)
{
    if (!($exception instanceof Stripe_Error)) {
        return false;
    }

    // The library puts cURL's number in its message. Without one it stopped at
    // its own certificate check, before the charge. No proxy or host, no
    // connection or no TLS session: nothing was sent either.
    if ($exception instanceof Stripe_ApiConnectionError) {
        return (preg_match('/\[errno (\d+)\]/', $exception->getMessage(), $match) === 1)
            && !in_array((int) $match[1], array(5, 6, 7, 35, 51, 58, 59, 60, 77), true);
    }

    $status = (int) $exception->getHttpStatus();

    return ($status >= 500) || (($status >= 200) && ($status < 300));
}

/**
 * What a payment alert is about, for the once-a-day rule of pg_ops_alert():
 * its order. The checkout and the payment callback both use it, so one order
 * is told once between them and another order is not held back. Pure.
 *
 * @param int $order_id
 * @return string
 */
function pg_payment_alert_subject($order_id)
{
    return 'order_' . (int) $order_id;
}

/**
 * Whether one of these alert texts is about an order: it names the order as
 * #<id>, as every line about a payment does. Pure.
 *
 * @param array $details
 * @param int   $order_id
 * @return bool
 */
function pg_payment_notice_names_order($details, $order_id)
{
    if ((int) $order_id <= 0) {
        return false;
    }

    foreach ((array) $details as $detail) {
        if (preg_match('/#' . (int) $order_id . '(?!\d)/', (string) $detail) === 1) {
            return true;
        }
    }

    return false;
}

/**
 * Whether the payment a visitor came back from is settled although its answer
 * was lost: the service's own message completed the order meanwhile, with the
 * payment the visitor went away with. An order completed by another payment
 * does not settle this one. Pure.
 *
 * @param array      $order  the orders row before the call
 * @param bool       $return the visitor's return from the service
 * @param array|null $now    the order's status and transaction_id after it
 * @return bool
 */
function pg_payment_unclear_settled($order, $return, $now)
{
    $payment = (string) ($order['transaction_id'] ?? '');

    return $return && ($payment !== '') && is_array($now)
        && in_array((string) ($now['status'] ?? ''), array('complete', 'exported'), true)
        && ((string) ($now['transaction_id'] ?? '') === $payment);
}

/**
 * Raises the operations alert of a checkout payment that got no clear answer
 * (pg_payment_unclear_line()): once per order a day, and not when the
 * service's own message about the order was told or completed it while the
 * checkout waited. A message names a placed order by its order number, so a
 * number another order has says nothing about this one.
 *
 * @param string $line   '' raises nothing
 * @param array  $order  the orders row before the call
 * @param bool   $return the visitor's return from the service
 * @param array  $io     stand-ins for tests: order(id), told(), number_taken(id), alert(code, detail, subject)
 * @return bool whether an alert was sent
 */
function pg_payment_unclear_alert($line, $order, $return, $io = array())
{
    if ((string) $line === '') {
        return false;
    }

    $order_id = (int) ($order['id'] ?? 0);

    $io += array(
        'order' => function ($id) {
            return db_item("SELECT status, transaction_id FROM orders WHERE id = '" . (int) $id . "'");
        },
        'told'  => function () {
            return db_values(
                "SELECT title FROM notifications
                WHERE (action = 'ops') AND (order_total = 'payment_notice')
                    AND (timestamp > '" . (time() - pg_ops_alert_window('payment_notice')) . "')");
        },
        'number_taken' => function ($id) {
            return (int) db_value("SELECT COUNT(*) FROM orders WHERE order_number = '" . (int) $id . "' AND id <> '" . (int) $id . "'") > 0;
        },
        // Read by the staff, so in the software language, not the visitor's.
        'alert' => function ($code, $detail, $subject) {
            return pg_staff_lang(function () use ($code, $detail, $subject) {
                return pg_ops_alert($code, $detail, $subject);
            });
        },
    );

    if (pg_payment_unclear_settled($order, $return, $io['order']($order_id))
        || (pg_payment_notice_names_order($io['told'](), $order_id) && !$io['number_taken']($order_id))) {
        return false;
    }

    $result = $io['alert']('payment_notice', (string) $line, pg_payment_alert_subject($order_id));

    return !empty($result['sent']);
}


/* ---------------------------------------------------------------------------
   Money back on an order (view_order.php, process_order_cancellation())
   --------------------------------------------------------------------------- */

/**
 * How the activity log names the service behind a driver.
 *
 * @param string $key
 * @return string '' for a key no driver answers to
 */
function pg_payment_log_name($key)
{
    $definition = pg_payment_driver($key);

    return ($definition === null) ? '' : $definition['log_name'];
}

/**
 * The driver that takes a payment made with a method now: a card (the method
 * 'Credit/Debit Card') goes to the driver of the Payment Gateway value, any
 * other method to the driver of that method, whichever gateway the store has.
 * Who took a placed order's payment is pg_payment_provider()'s to say.
 *
 * @param string      $method  a payment method
 * @param string|null $gateway the Payment Gateway value; null for the store's
 *                             own (ECOMMERCE_PAYMENT_GATEWAY)
 * @return string driver key, '' when no driver serves it
 */
function pg_payment_order_driver($method, $gateway = null)
{
    if ($gateway === null) {
        $gateway = defined('ECOMMERCE_PAYMENT_GATEWAY') ? ECOMMERCE_PAYMENT_GATEWAY : '';
    }

    return ((string) $method === 'Credit/Debit Card')
        ? pg_payment_driver_for_gateway((string) $gateway)
        : pg_payment_driver_for_method((string) $method);
}

/**
 * The driver an order's money is given back through
 * (pg_payment_provider_driver()).
 *
 * @param array|string $order   the orders row (payment_method,
 *                              transaction_id, payment_driver), or a payment
 *                              method alone
 * @param string|null  $gateway as in pg_payment_order_driver()
 * @return string driver key, '' when the order's driver cannot refund
 */
function pg_payment_refund_driver($order, $gateway = null)
{
    return pg_payment_provider_driver($order, 'refund', $gateway);
}

/**
 * The name of the lock every refund that adds to orders.refunded_amount runs
 * under (the order screen's, a return's, a store credit refund), so a second
 * request for one order cannot read the refunded total before the first one
 * has written it. GET_LOCK names belong to the whole database server, so the
 * name carries the database.
 *
 * @param int         $order_id
 * @param string|null $database database@host; null = the connection's
 * @return string
 */
function pg_payment_refund_lock_name($order_id, $database = null)
{
    if ($database === null) {
        $database = defined('DB_DATABASE') ? DB_DATABASE . '@' . (defined('DB_HOST') ? DB_HOST : '') : (string) db_value("SELECT DATABASE()");
    }

    return 'pg_refund_' . md5((string) $database) . '_' . (int) $order_id;
}

/**
 * Seconds a return's refund or a store credit refund waits for the order's
 * payment refund lock (pg_payment_refund_lock_name()): long enough for the
 * order screen's call to the payment service and the write that follows.
 *
 * @return int
 */
function pg_payment_refund_lock_wait()
{
    return 30;
}

/**
 * Takes named locks in the order given, each waiting up to $wait seconds.
 * When one cannot be had, the ones already taken are let go, so a refusal
 * holds nothing. Every caller lists the return lock before the payment
 * refund lock (pg_return_refund_lock_names()); taking them the other way
 * round could leave two requests each waiting for the other's lock.
 *
 * @param array $names lock names, in the order they are taken
 * @param int   $wait  seconds each GET_LOCK waits
 * @return bool true when every lock is held
 */
function pg_payment_refund_locks_take(array $names, $wait)
{
    $taken = array();

    foreach ($names as $name) {
        if ((int) db_value("SELECT GET_LOCK('" . e((string) $name) . "', " . max(0, (int) $wait) . ")") !== 1) {
            pg_payment_refund_locks_release($taken);

            return false;
        }

        $taken[] = (string) $name;
    }

    return true;
}

/**
 * Lets go of locks pg_payment_refund_locks_take() took, the last one first.
 *
 * @param array $names lock names, in the order they were taken
 * @return void
 */
function pg_payment_refund_locks_release(array $names)
{
    foreach (array_reverse($names) as $name) {
        db_value("SELECT RELEASE_LOCK('" . e((string) $name) . "')");
    }
}

/**
 * Why a refund is refused when the order's refunded amount is no longer the
 * one its screen showed, or ''. Asked under the order's payment refund lock,
 * so the amount read cannot move before the refund is written.
 *
 * @param mixed $was   the refunded amount posted (minor units), null when the
 *                     form carried none
 * @param array $order the orders row now
 * @return string plain text
 */
function pg_order_refund_moved_error($was, array $order)
{
    $now = (int) round((float) ($order['refunded_amount'] ?? 0));

    if (!is_scalar($was) || (preg_match('/^\d{1,18}$/', (string) $was) !== 1) || ((int) $was === $now)) {
        return '';
    }

    return lang(array(
        'string' => '{var:1} was refunded on this order after you opened this screen, so this refund was not made. Check what is left and refund again if it is still due.',
        'vars'   => array(pg_order_money($order, max(0, $now - (int) $was)))));
}

/**
 * The refunded_amount value that adds a refund to an order's refunded total.
 * It adds to the column rather than writing a total read earlier: a return or
 * a store credit refund recorded while the payment service was answering adds
 * its own amount, and a written-back total would drop it.
 *
 * @param int|float $cents amount refunded, in minor units
 * @return string SQL expression for "SET refunded_amount = ..."
 */
function pg_order_refunded_add_expr($cents)
{
    return 'COALESCE(refunded_amount, 0) + ' . (int) round((float) $cents);
}

/**
 * The driver that voids an order's payment when the order is cancelled. A
 * gateway that is not driver-based leaves the refund to the operator.
 *
 * @param array|string $order   as for pg_payment_refund_driver()
 * @param string|null  $gateway as in pg_payment_order_driver()
 * @return string driver key, '' when the order's driver cannot cancel
 */
function pg_payment_cancel_driver($order, $gateway = null)
{
    return pg_payment_provider_driver($order, 'cancel', $gateway);
}

/**
 * What a cancellation records after asking a driver to void the payment, and
 * the activity log lines that say so: the driver's own lines first, then the
 * cancellation's.
 *
 * @param string $order_number   how the lines name the order
 *                               (pg_order_log_number(): its order number, the
 *                               row id only for a cart without one)
 * @param string $transaction_id orders.transaction_id, the reference when the
 *                               service names none
 * @param array  $answer         pg_payment_call() of cancel()
 * @param string $service        pg_payment_log_name()
 * @return array refund_status ('refunded' or 'manual_required'),
 *               refund_reference, log, refusal (the service's own words for
 *               why the money did not go back, '' when it gave none)
 */
function pg_payment_cancel_outcome($order_number, $transaction_id, $answer, $service)
{
    $order_number = (string) $order_number;
    $answer = pg_payment_answer('cancel', $answer);
    $log = $answer['log'];

    if ($answer['success']) {
        $reference = ($answer['refund_reference'] !== '') ? $answer['refund_reference'] : (string) $transaction_id;
        $log[] = pg_log_lang(array('string' => 'Auto-refund SUCCESS via {var:1} — order #{var:2} (payment {var:3}).', 'vars' => array($service, $order_number, $reference)));

        return array('refund_status' => 'refunded', 'refund_reference' => $reference, 'log' => $log, 'refusal' => '');
    }

    $message = (isset($answer['raw']['message']) && is_scalar($answer['raw']['message'])) ? (string) $answer['raw']['message'] : '';

    if ($answer['unclear'] && !isset($answer['raw']['exception'])) {
        $log[] = pg_log_lang(array(
            'string' => 'Auto-refund got NO CLEAR ANSWER from {var:1} — order #{var:2}. The money may have been sent. Gateway message: {var:3}',
            'vars'   => array($service, $order_number, ($message !== '') ? $message : pg_log_lang(array('string' => '(no message)')))));
    } elseif (isset($answer['raw']['exception'])) {
        $log[] = pg_log_lang(array('string' => 'Auto-refund EXCEPTION — order #{var:1}. MANUAL REFUND REQUIRED. {var:2}', 'vars' => array($order_number, $message)));
    } else {
        $log[] = pg_log_lang(array(
            'string' => 'Auto-refund FAILED via {var:1} — order #{var:2}. MANUAL REFUND REQUIRED. Gateway message: {var:3}',
            'vars'   => array($service, $order_number, ($message !== '') ? $message : pg_log_lang(array('string' => '(no message)')))));
    }

    // An exception's text is PHP's, for the log alone.
    return array('refund_status' => 'manual_required', 'refund_reference' => '', 'log' => $log, 'refusal' => isset($answer['raw']['exception']) ? '' : trim($message));
}

/**
 * The legacy gateways' secret config columns and their widths. Each is kept
 * sealed with the site's key ("pgenc2:<iv tag ciphertext>"), never printed back
 * into the settings form; a plain value saved before still reads.
 *
 * @return array column => VARCHAR width
 */
function pg_gateway_secret_fields()
{
    return array(
        'ecommerce_authorizenet_transaction_key' => 100,
        'ecommerce_paypal_payflow_pro_password' => 100,
        'ecommerce_paypal_payments_pro_api_password' => 100,
        'ecommerce_paypal_express_checkout_api_password' => 100,
        'ecommerce_iyzipay_secret_key' => 255,
    );
}

/**
 * The legacy gateways' other keys and passwords. They stay plain in their
 * columns (a sealed Stripe key or PayPal signature would not fit them), but
 * like the sealed ones they are drawn as the mask on the Commerce card, so a
 * manager who opens the card never receives them in the page.
 *
 * @return array column names
 */
function pg_gateway_masked_fields()
{
    return array(
        'ecommerce_clearcommerce_password',
        'ecommerce_paypal_payments_pro_api_signature',
        'ecommerce_sage_merchant_key',
        'ecommerce_stripe_api_key',
        'ecommerce_paypal_express_checkout_api_signature',
        'ecommerce_givex_password',
    );
}

/**
 * The value to store for a masked key: a blank or masked box keeps the
 * stored one, a typed one replaces it. Pure.
 *
 * @param mixed $posted
 * @param string $stored
 * @return string
 */
function pg_gateway_masked_for_save($posted, $stored)
{
    $posted = trim((string) $posted);

    if (($posted === '') || ($posted === pg_gateway_secret_mask())) {
        return (string) $stored;
    }

    return $posted;
}

/**
 * The Givex password to store. Givex sends it inside every request to the
 * primary and secondary hostnames, so a kept password goes only to the hosts
 * it was saved for: when a hostname changes (or one is added) and the box is
 * blank, the save is refused, else a manager could send the stored password
 * to a server of their choice. With both hostnames cleared it is dropped.
 * Pure.
 *
 * @param mixed $posted
 * @param string $stored
 * @param array $old_hosts stored primary and secondary hostname
 * @param array $new_hosts posted primary and secondary hostname
 * @return array value (string), refused (bool)
 */
function pg_givex_password_for_save($posted, $stored, array $old_hosts, array $new_hosts)
{
    $posted = trim((string) $posted);
    $stored = (string) $stored;

    if (($posted !== '') && ($posted !== pg_gateway_secret_mask())) {
        return array('value' => $posted, 'refused' => false);
    }

    if ($stored === '') {
        return array('value' => '', 'refused' => false);
    }

    $hosts = function (array $list) {
        return array_map(function ($host) {
            return strtolower(trim((string) $host));
        }, array_values(array_pad($list, 2, '')));
    };

    $old = $hosts($old_hosts);
    $new = $hosts($new_hosts);

    if ($old === $new) {
        return array('value' => $stored, 'refused' => false);
    }

    if (implode('', $new) === '') {
        return array('value' => '', 'refused' => false);
    }

    return array('value' => $stored, 'refused' => true);
}

/**
 * What the settings form prints for a stored secret. A box posted back with it
 * unchanged keeps the stored value.
 *
 * @return string
 */
function pg_gateway_secret_mask()
{
    return '********';
}

/**
 * @param string $stored config value, sealed or plain
 * @return string the mask when a secret is stored, else ''
 */
function pg_gateway_secret_shown($stored)
{
    return ((string) $stored !== '') ? pg_gateway_secret_mask() : '';
}

/**
 * The secret sealed with $key in the authenticated form every sealed value
 * uses (pg_sealed_value_seal()): "pgenc2:" + base64 of the 12-byte IV, the
 * 16-byte GCM tag and the ciphertext. The tag makes a wrong key or a changed
 * byte fail instead of opening to garbage. Without a key (or OpenSSL) nothing
 * can be sealed and the value is returned as it is, as it was stored before.
 *
 * @param string $plain
 * @param string $key   the site's ENCRYPTION_KEY
 * @return string
 */
function pg_gateway_secret_seal($plain, $key)
{
    $plain = (string) $plain;

    if ($plain === '') {
        return $plain;
    }

    $sealed = pg_sealed_value_seal($plain, $key);

    return ($sealed === '') ? $plain : $sealed;
}

/**
 * The secret a stored value holds: a plain value as it is, a sealed one opened
 * with $key. The first sealed form ("pgenc1:<ciphertext>:<iv>", AES-256-CBC
 * without a MAC) still opens; a wrong key can pass its padding check about
 * once in 256 tries, so a save seals it again in the authenticated form.
 *
 * @param string $stored
 * @param string $key
 * @return string|null null for a sealed value that does not open with $key
 */
function pg_gateway_secret_open($stored, $key)
{
    $stored = (string) $stored;

    if (pg_sealed_value_is_sealed($stored)) {
        return pg_sealed_value_open($stored, $key);
    }

    if (strpos($stored, 'pgenc1:') !== 0) {
        return $stored;
    }

    $parts = explode(':', substr($stored, 7), 2);

    if ((count($parts) !== 2) || ((string) $key === '') || !function_exists('openssl_decrypt')) {
        return null;
    }

    $cipher = base64_decode($parts[0], true);
    $iv = base64_decode($parts[1], true);

    if (($cipher === false) || ($iv === false) || (strlen($iv) !== 16)) {
        return null;
    }

    $plain = openssl_decrypt($cipher, 'aes-256-cbc', hash('sha256', (string) $key, true), OPENSSL_RAW_DATA, $iv);

    return ($plain === false) ? null : $plain;
}

/**
 * The secret init.php gives the gateways as a constant, opened with the site's
 * key; '' when a sealed value does not open.
 *
 * @param string $stored
 * @return string
 */
function pg_gateway_secret_value($stored)
{
    $plain = pg_gateway_secret_open($stored, defined('ENCRYPTION_KEY') ? (string) ENCRYPTION_KEY : '');

    return ($plain === null) ? '' : $plain;
}

/**
 * The longest secret whose sealed form fits a column of $width characters.
 *
 * @param int $width
 * @return int
 */
function pg_gateway_secret_max_length($width)
{
    // "pgenc2:" + base64 of IV (12) + tag (16) + ciphertext (as long as the
    // secret, GCM has no padding).
    return max(0, (int) floor(((int) $width - 7) / 4) * 3 - 28);
}

/**
 * @param string $plain
 * @param int    $width
 * @return bool
 */
function pg_gateway_secret_fits($plain, $width)
{
    return strlen((string) $plain) <= pg_gateway_secret_max_length($width);
}

/**
 * The value a settings save writes. A blank or masked box keeps the stored
 * secret: one in the current sealed form that needs no new key is written
 * back unchanged, a plain or first-form one is sealed in the current form,
 * and one that no longer opens is left alone rather than wiped. A new value
 * replaces it. A kept secret too long to seal into the column (a new one is
 * refused before the save) keeps a first-form seal under the same key, else
 * stays plain.
 *
 * @param string $posted   the box as posted
 * @param string $stored   the config value
 * @param string $old_key  the key the stored value is sealed with
 * @param string $new_key  the key to seal with (another one after a reset)
 * @param int    $width    the column's width
 * @return string
 */
function pg_gateway_secret_for_save($posted, $stored, $old_key, $new_key, $width)
{
    $posted = trim((string) $posted);
    $stored = (string) $stored;

    if (($posted === '') || ($posted === pg_gateway_secret_mask())) {
        $plain = pg_gateway_secret_open($stored, $old_key);

        if ($plain === null) {
            return $stored;
        }

        if ((strpos($stored, 'pgenc2:') === 0) && ((string) $old_key === (string) $new_key)) {
            return $stored;
        }
    } else {
        $plain = $posted;
    }

    if (!pg_gateway_secret_fits($plain, $width)) {
        $same_key = ((string) $old_key === (string) $new_key) && ($stored !== '') && ($plain === pg_gateway_secret_open($stored, $old_key));

        return ($same_key && (strpos($stored, 'pgenc1:') === 0)) ? $stored : $plain;
    }

    return pg_gateway_secret_seal($plain, $new_key);
}

/**
 * Keep the fee a payment service named for an order's payment as the order's
 * payment cost in the Accounting module (erp_order_profit_record_fee()). Only
 * with the module on: off, nothing is loaded, read or written.
 *
 * @param int   $order_id
 * @param array $answer  pg_payment_answer() of the operation that took the payment
 * @return bool  whether the cost row was written
 */
function pg_payment_fee_record($order_id, $answer)
{
    if (!defined('ERP_ENABLED') || !ERP_ENABLED || !is_array($answer) || !isset($answer['fee']) || !is_int($answer['fee'])) {
        return false;
    }

    // The gate every file under includes/erp/ checks; the ERP bootstrap
    // defines it the same way.
    if (!defined('PG_ERP_ENTRY')) {
        define('PG_ERP_ENTRY', true);
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/erp/order_profit.php');

    return erp_order_profit_record_fee((int) $order_id, $answer, true);
}

/* ---------------------------------------------------------------------------
   The card gateways' keys, each typed on its page of Connections
   --------------------------------------------------------------------------- */

/**
 * The eight card gateways of the Payment Gateway list whose keys are kept
 * in config columns, by their Connections page (registry key): the stored
 * gateway value, the name, and each key's column with its label, kind and
 * column width. Kinds: 'text' (drawn back), 'sealed' (pg_gateway_secret_
 * fields(), sealed with the site's key), 'masked' (pg_gateway_masked_
 * fields(), plain but never drawn back), 'pem' (the name of an uploaded
 * PEM file). Mode and Transaction Type are store settings: they stay on
 * the Payment Methods card.
 *
 * @return array page key => definition
 */
function pg_payment_gateway_connections()
{
    return array(
        'iyzico' => array('gateway' => 'Iyzipay', 'label' => 'iyzico', 'fields' => array(
            'ecommerce_iyzipay_api_key'    => array('label' => lang('API Key'), 'kind' => 'text', 'width' => 255),
            'ecommerce_iyzipay_secret_key' => array('label' => lang('Secret Key'), 'kind' => 'sealed', 'width' => 255),
        )),
        'stripe_classic' => array('gateway' => 'Stripe', 'label' => 'Stripe (classic)', 'fields' => array(
            'ecommerce_stripe_api_key' => array('label' => lang('API Key'), 'kind' => 'masked', 'width' => 255, 'help' => lang('Enter the Test or Live Secret Key')),
        )),
        'payflow_pro' => array('gateway' => 'PayPal Payflow Pro', 'label' => 'PayPal Payflow Pro', 'fields' => array(
            'ecommerce_paypal_payflow_pro_partner'        => array('label' => lang('Partner'), 'kind' => 'text', 'width' => 100),
            'ecommerce_paypal_payflow_pro_merchant_login' => array('label' => lang('Merchant Login'), 'kind' => 'text', 'width' => 100),
            'ecommerce_paypal_payflow_pro_user'           => array('label' => lang('User'), 'kind' => 'text', 'width' => 100),
            'ecommerce_paypal_payflow_pro_password'       => array('label' => lang('Password'), 'kind' => 'sealed', 'width' => 100),
        )),
        'payments_pro' => array('gateway' => 'PayPal Payments Pro', 'label' => 'PayPal Payments Pro', 'fields' => array(
            'ecommerce_paypal_payments_pro_api_username'  => array('label' => lang('API Username'), 'kind' => 'text', 'width' => 100),
            'ecommerce_paypal_payments_pro_api_password'  => array('label' => lang('API Password'), 'kind' => 'sealed', 'width' => 100),
            'ecommerce_paypal_payments_pro_api_signature' => array('label' => lang('API Signature'), 'kind' => 'masked', 'width' => 100),
        )),
        'authorize_net' => array('gateway' => 'Authorize.Net', 'label' => 'Authorize.Net', 'fields' => array(
            'ecommerce_authorizenet_api_login_id'    => array('label' => lang('API Login ID'), 'kind' => 'text', 'width' => 100),
            'ecommerce_authorizenet_transaction_key' => array('label' => lang('Transaction Key'), 'kind' => 'sealed', 'width' => 100),
        )),
        'clearcommerce' => array('gateway' => 'ClearCommerce', 'label' => 'ClearCommerce', 'fields' => array(
            'ecommerce_clearcommerce_client_id' => array('label' => lang('Client ID'), 'kind' => 'text', 'width' => 100),
            'ecommerce_clearcommerce_user_id'   => array('label' => lang('User ID'), 'kind' => 'text', 'width' => 100),
            'ecommerce_clearcommerce_password'  => array('label' => lang('Password'), 'kind' => 'masked', 'width' => 100),
        )),
        'first_data' => array('gateway' => 'First Data Global Gateway', 'label' => 'First Data', 'fields' => array(
            'ecommerce_first_data_global_gateway_store_number'  => array('label' => lang('Store Number'), 'kind' => 'text', 'width' => 100),
            'ecommerce_first_data_global_gateway_pem_file_name' => array('label' => lang('PEM File'), 'kind' => 'pem', 'width' => 100),
        )),
        'sage' => array('gateway' => 'Sage', 'label' => 'Sage', 'fields' => array(
            'ecommerce_sage_merchant_id'  => array('label' => lang('Merchant ID'), 'kind' => 'text', 'width' => 100),
            'ecommerce_sage_merchant_key' => array('label' => lang('Merchant Key'), 'kind' => 'masked', 'width' => 100),
        )),
    );
}

/**
 * The page of Connections that holds a card gateway's keys.
 *
 * @param string $gateway a Payment Gateway value
 * @return string page key, '' when its keys are not kept there
 */
function pg_payment_gateway_connection_for($gateway)
{
    foreach (pg_payment_gateway_connections() as $id => $definition) {
        if ($definition['gateway'] === (string) $gateway) {
            return $id;
        }
    }

    return '';
}

/**
 * Every config column the gateways' pages write; the Payment Methods
 * card no longer draws or writes them.
 *
 * @return array column names
 */
function pg_payment_gateway_connection_columns()
{
    $columns = array();

    foreach (pg_payment_gateway_connections() as $definition) {
        $columns = array_merge($columns, array_keys($definition['fields']));
    }

    return $columns;
}

/**
 * Whether a gateway's keys are all there (but an optional one). A sealed secret counts as there
 * when one is stored: whether it still opens is the checkout's concern, as
 * before. Pure.
 *
 * @param array $definition pg_payment_gateway_connections() entry
 * @param array $stored     column => config value
 * @return bool
 */
function pg_payment_gateway_connected($definition, $stored)
{
    foreach ($definition['fields'] as $column => $field) {
        if (!empty($field['optional'])) {
            continue;
        }

        if (!isset($stored[$column]) || (trim((string) $stored[$column]) === '')) {
            return false;
        }
    }

    return true;
}

/**
 * Whether any of a gateway's keys is stored (Disconnect is offered). Pure.
 *
 * @param array $definition
 * @param array $stored
 * @return bool
 */
function pg_payment_gateway_stored($definition, $stored)
{
    foreach (array_keys($definition['fields']) as $column) {
        if (isset($stored[$column]) && (trim((string) $stored[$column]) !== '')) {
            return true;
        }
    }

    return false;
}

/**
 * What a save on a gateway's page writes. A text or PEM box is written as
 * typed (trimmed); a secret box left empty or masked keeps the stored one,
 * a typed one replaces it (sealed in the current form for a sealed column).
 * A value longer than its column, or a new sealed one that would not fit
 * sealed, is marked and nothing is written. Only changed columns are
 * returned. Pure.
 *
 * @param array  $definition pg_payment_gateway_connections() entry
 * @param array  $post       the page's form
 * @param array  $stored     column => config value
 * @param string $key        the site's ENCRYPTION_KEY
 * @return array 'values' (column => value to write), 'marks' (column => message)
 */
function pg_payment_gateway_keys_decide($definition, $post, $stored, $key)
{
    $decision = array('values' => array(), 'marks' => array());

    foreach ($definition['fields'] as $column => $field) {
        $posted = (isset($post[$column]) && is_string($post[$column])) ? trim($post[$column]) : '';
        $was = isset($stored[$column]) ? (string) $stored[$column] : '';
        $typed = ($posted !== '') && ($posted !== pg_gateway_secret_mask());

        if ($field['kind'] === 'sealed') {
            if ($typed && !pg_gateway_secret_fits($posted, $field['width'])) {
                $decision['marks'][$column] = lang(array('string' => 'This secret is too long to be stored encrypted; at most {var:1} characters.', 'vars' => array(pg_gateway_secret_max_length($field['width']))));
                continue;
            }

            $value = $typed ? pg_gateway_secret_for_save($posted, $was, $key, $key, $field['width']) : $was;
        } elseif ($field['kind'] === 'masked') {
            $value = pg_gateway_masked_for_save($posted, $was);
        } else {
            $value = $posted;
        }

        if (strlen($value) > $field['width']) {
            $decision['marks'][$column] = lang(array('string' => 'At most {var:1} characters.', 'vars' => array($field['width'])));
            continue;
        }

        if ($value !== $was) {
            $decision['values'][$column] = $value;
        }
    }

    if ($decision['marks']) {
        $decision['values'] = array();
    }

    return $decision;
}

/**
 * The mark on the card's Payment Gateway when a gateway is newly chosen
 * whose keys are not on its page of Connections yet. An unchanged choice
 * is never refused, so a running store keeps saving its card. Pure.
 *
 * @param string $posted    the gateway chosen on the card
 * @param string $was       the stored gateway
 * @param bool   $card_on   the Credit/Debit Card method is switched on
 * @param array  $stored    column => config value
 * @return string '' or the message
 */
function pg_payment_gateway_choice_refusal($posted, $was, $card_on, $stored)
{
    $posted = (string) $posted;

    if (!$card_on || ($posted === (string) $was)) {
        return '';
    }

    $id = pg_payment_gateway_connection_for($posted);

    if ($id === '') {
        return '';
    }

    $definitions = pg_payment_gateway_connections();

    if (pg_payment_gateway_connected($definitions[$id], $stored)) {
        return '';
    }

    return lang(array('string' => 'Set up the {var:1} keys on its page of Connections first.', 'vars' => array(h($definitions[$id]['label']))));
}

/**
 * The address of a gateway's page on Connections, returning to the card
 * that leads there (Payment Methods, Gift Cards & Rewards, Shipping).
 *
 * @param string $id   page key
 * @param string $card the card's anchor in Ecommerce
 * @return string
 */
function pg_payment_gateway_connections_url($id, $card = 'pgset-payments')
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/connections_screen.php');

    return (defined('PATH') ? PATH : '') . (defined('SOFTWARE_DIRECTORY') ? SOFTWARE_DIRECTORY : '')
        . '/' . pg_connections_lead_url((string) $id, 'commerce', $card);
}

/**
 * One gateway's connection on the Payment Methods card, shown while the
 * Payment Gateway select names it (show_or_hide_ecommerce_payment_gateway()
 * in backend.src.js switches it by data-pg-gateway-connection). Pure.
 *
 * @param string $id         page key
 * @param array  $definition pg_payment_gateway_connections() entry
 * @param array  $stored     column => config value
 * @param bool   $shown
 * @return string HTML
 */
function pg_payment_gateway_connection_html($id, $definition, $stored, $shown)
{
    $connected = pg_payment_gateway_connected($definition, $stored);

    return pg_payment_connection_block_html('pgsub-gateway-' . $id . '-connection', $definition['label'], $connected,
        $connected
            ? lang('The keys are kept on the gateway\'s page of Connections.')
            : lang('The keys are missing, so card payments cannot be taken with this gateway. Enter them on its page of Connections.'),
        pg_payment_gateway_connections_url($id), ' data-pg-gateway-connection="' . h($definition['gateway']) . '"' . ($shown ? '' : ' style="display: none"'));
}

/**
 * A service's connection as the Payment Methods card shows it: its name,
 * Connected or Not connected, a line, and the way to its page. Pure.
 *
 * @param string $block_id   the block's id
 * @param string $label      the service's name
 * @param bool   $connected
 * @param string $line       the line under it, translated
 * @param string $url        its page of Connections
 * @param string $attributes more attributes of the block, already escaped
 * @return string HTML
 */
function pg_payment_connection_block_html($block_id, $label, $connected, $line, $url, $attributes = '')
{
    return '
                                                                                        <div class="col-12" id="' . h($block_id) . '"' . $attributes . '>
                                                                                            <div class="d-flex flex-column align-items-start gap-2">
                                                                                                <div class="d-flex flex-wrap align-items-center gap-3"><span class="fw-semibold">' . h(lang(array('string' => '{var:1} connection', 'vars' => $label))) . '</span>' . ($connected
                                                                                                    ? '<span class="pg-pill pg-tone-teal">' . h(lang('Connected')) . '</span>'
                                                                                                    : '<span class="pg-pill pg-tone-gray">' . h(lang('Not connected')) . '</span>') . '</div>
                                                                                                <div class="form-text mt-0">' . h($line) . '</div>
                                                                                                <a class="pg-button pg-button-quiet pg-button-sm" href="' . h($url) . '">' . h($connected ? lang('Manage in Connections') : lang('Connect in Connections')) . '</a>
                                                                                            </div>
                                                                                        </div>';
}

/**
 * The connection blocks of every gateway kept on Connections, for the
 * Payment Gateway box.
 *
 * @param string $gateway      the stored gateway
 * @param bool   $card_enabled the Credit/Debit Card method is on
 * @param array  $stored       column => config value
 * @return string HTML
 */
function pg_payment_gateway_connections_html($gateway, $card_enabled, $stored)
{
    $html = '';

    foreach (pg_payment_gateway_connections() as $id => $definition) {
        $html .= pg_payment_gateway_connection_html($id, $definition, $stored, $card_enabled && ($definition['gateway'] === (string) $gateway));
    }

    return $html;
}

/**
 * The stored keys of every gateway kept on Connections.
 *
 * @return array column => config value
 */
function pg_payment_gateway_connection_stored()
{
    $row = db_item("SELECT " . implode(', ', pg_payment_gateway_connection_columns()) . " FROM config LIMIT 1");

    return is_array($row) ? $row : array();
}

/**
 * Whether a card gateway kept on Connections takes the card payments: the
 * Credit/Debit Card method is on, the Payment Gateway is this one and all
 * its keys are stored. The registry's state reader for its row.
 *
 * @param string $id page key of pg_payment_gateway_connections()
 * @return bool
 */
function pg_payment_gateway_ready($id)
{
    $definitions = pg_payment_gateway_connections();

    if (!isset($definitions[$id]) || !defined('ECOMMERCE_CREDIT_DEBIT_CARD') || !ECOMMERCE_CREDIT_DEBIT_CARD
        || !defined('ECOMMERCE_PAYMENT_GATEWAY') || (ECOMMERCE_PAYMENT_GATEWAY !== $definitions[$id]['gateway'])) {
        return false;
    }

    return pg_payment_gateway_connected($definitions[$id], pg_payment_gateway_connection_stored());
}

/* ---------------------------------------------------------------------------
   The payment drivers' keys, each typed on its page of Connections
   --------------------------------------------------------------------------- */

/**
 * The shipped drivers whose keys are typed on their own page of
 * Connections, the page's key being the driver's. An add-on driver keeps
 * all its fields on the Payment Methods card. Pure.
 *
 * @return array driver keys
 */
function pg_payment_driver_pages()
{
    return array('stripe', 'paypal', 'paytr');
}

/**
 * @param string $key
 * @return bool
 */
function pg_payment_driver_has_page($key)
{
    return in_array((string) $key, pg_payment_driver_pages(), true);
}

/**
 * One part of a driver's fields: 'keys' (text and secret boxes: what
 * connects the site to the service, typed on its page of Connections) or
 * 'card' (selects and switches: the store's choices, such as Mode, kept on
 * the Payment Methods card). Pure.
 *
 * @param array  $fields pg_payment_fields()
 * @param string $part   'keys' or 'card'
 * @return array list
 */
function pg_payment_fields_part($fields, $part)
{
    $part_fields = array();

    foreach ($fields as $field) {
        if (in_array($field['type'], array('text', 'secret'), true) === ($part === 'keys')) {
            $part_fields[] = $field;
        }
    }

    return $part_fields;
}

/**
 * Whether every required key of a driver is stored (a secret only when the
 * site's key can read it). Pure.
 *
 * @param array $fields   pg_payment_fields()
 * @param array $settings pg_payment_settings()
 * @return bool
 */
function pg_payment_driver_keys_complete($fields, $settings)
{
    foreach (pg_payment_fields_part($fields, 'keys') as $field) {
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
 * @param array $fields   pg_payment_fields()
 * @param array $settings pg_payment_settings()
 * @return bool
 */
function pg_payment_driver_keys_stored($fields, $settings)
{
    if (!empty($settings['secret_stored'])) {
        return true;
    }

    foreach (pg_payment_fields_part($fields, 'keys') as $field) {
        if (($field['type'] === 'text') && isset($settings['values'][$field['name']]) && (trim((string) $settings['values'][$field['name']]) !== '')) {
            return true;
        }
    }

    return false;
}

/**
 * The mark on the Payment Methods card when a driver with a page of
 * Connections is newly chosen (a card gateway) or switched on (a payment
 * method of its own) while its keys are missing there. What was already
 * taking payments is never refused, so a running store keeps saving. Pure.
 *
 * @param array $definition pg_payment_driver()
 * @param array $fields     pg_payment_fields()
 * @param array $settings   pg_payment_settings()
 * @param bool  $active     the post makes it take payments
 * @param bool  $was_active it was chosen or switched on before
 * @return string '' or the message
 */
function pg_payment_driver_choice_refusal($definition, $fields, $settings, $active, $was_active)
{
    if (!$active || $was_active || pg_payment_driver_keys_complete($fields, $settings)) {
        return '';
    }

    return lang(array('string' => 'Set up the {var:1} keys on its page of Connections first.', 'vars' => array(h($definition['label']))));
}

/**
 * A driver's fields as the Payment Methods card draws them: all of them, or
 * for a driver with a page of Connections its choices and its connection.
 *
 * @param array $definition pg_payment_driver()
 * @param array $fields     pg_payment_fields()
 * @param array $settings   pg_payment_settings()
 * @return string HTML
 */
function pg_payment_settings_card_fields_html($definition, $fields, $settings)
{
    if (!pg_payment_driver_has_page($definition['key'])) {
        return pg_payment_settings_fields_html($definition, $fields, $settings);
    }

    return pg_payment_settings_fields_html($definition, pg_payment_fields_part($fields, 'card'), $settings, false)
        . pg_payment_driver_connection_html($definition, $fields, $settings);
}

/**
 * A driver's connection on the Payment Methods card. Pure.
 *
 * @param array $definition pg_payment_driver()
 * @param array $fields     pg_payment_fields()
 * @param array $settings   pg_payment_settings()
 * @return string HTML
 */
function pg_payment_driver_connection_html($definition, $fields, $settings)
{
    $connected = pg_payment_driver_keys_complete($fields, $settings) && !empty($settings['readable']);

    if ($definition['kind'] === 'card') {
        $line = $connected
            ? lang('The keys are kept on the gateway\'s page of Connections.')
            : lang('The keys are missing, so card payments cannot be taken with this gateway. Enter them on its page of Connections.');
    } else {
        $line = pg_payment_method_connection_line($connected, !empty($settings['enabled']));
    }

    return pg_payment_connection_block_html('pgsub-payment-' . $definition['key'] . '-connection', $definition['label'], $connected, $line, pg_payment_gateway_connections_url($definition['key']));
}

/**
 * The post a driver's page of Connections gives pg_payment_settings_decide():
 * its keys as typed, the marker, and for a payment method of its own the
 * switch as stored, which only the card changes. Pure.
 *
 * @param array $definition pg_payment_driver()
 * @param array $fields     pg_payment_fields()
 * @param array $post       the page's form
 * @param array $settings   pg_payment_settings()
 * @return array
 */
function pg_payment_driver_page_post($definition, $fields, $post, $settings)
{
    $key = $definition['key'];
    $page_post = array(pg_payment_input_name($key, 'present') => '1');

    foreach (pg_payment_fields_part($fields, 'keys') as $field) {
        $input = pg_payment_input_name($key, $field['name']);
        $page_post[$input] = (isset($post[$input]) && is_string($post[$input])) ? $post[$input] : '';
    }

    if (!empty($settings['enabled'])) {
        $page_post[pg_payment_input_name($key, 'enabled')] = '1';
    }

    return $page_post;
}

/**
 * Whether a driver with a page of Connections takes payments: a card
 * gateway chosen with the Credit/Debit Card method on, or a payment method
 * switched on, with every required key stored. The registry's state reader
 * for its row.
 *
 * @param string $key
 * @return bool
 */
function pg_payment_driver_ready($key)
{
    $definition = pg_payment_driver($key);

    if (($definition === null) || !pg_payment_driver_has_page($key)) {
        return false;
    }

    $settings = pg_payment_settings($key);

    if ($definition['kind'] === 'card') {
        $taking = defined('ECOMMERCE_CREDIT_DEBIT_CARD') && ECOMMERCE_CREDIT_DEBIT_CARD
            && defined('ECOMMERCE_PAYMENT_GATEWAY') && (ECOMMERCE_PAYMENT_GATEWAY === $definition['gateway']);
    } else {
        $taking = $settings['enabled'];
    }

    return $taking && pg_payment_driver_keys_complete(pg_payment_fields($key), $settings);
}

/**
 * Removes a driver's keys (Disconnect on its page of Connections): its key
 * boxes are emptied and its secrets dropped; the store's choices and the
 * switch stay.
 *
 * @param string $key
 * @param int    $user_id
 * @return bool false when nothing is kept for it here
 */
function pg_payment_settings_forget_keys($key, $user_id)
{
    if (!pg_connect_schema_ready() || (pg_payment_driver($key) === null)) {
        return false;
    }

    $provider = pg_payment_settings_key($key);
    $existing = db_item("SELECT options FROM connect_apps WHERE provider = '" . e($provider) . "'");

    if (!is_array($existing)) {
        return false;
    }

    $options = json_decode((string) $existing['options'], true);
    $options = is_array($options) ? array_filter($options, 'is_scalar') : array();

    foreach (pg_payment_fields_part(pg_payment_fields($key), 'keys') as $field) {
        unset($options[$field['name']]);
    }

    // Every secret a driver with a page declares is one of its keys.
    db("UPDATE connect_apps SET
        secret = '',
        options = '" . e(json_encode((object) $options)) . "',
        updated_user_id = '" . (int) $user_id . "',
        updated_timestamp = UNIX_TIMESTAMP()
        WHERE provider = '" . e($provider) . "'");

    pg_payment_settings($key, true);

    return true;
}

/* ---------------------------------------------------------------------------
   PayPal Express Checkout's and Givex's keys, typed on a page of Connections
   --------------------------------------------------------------------------- */

/**
 * The payment services beside the card whose keys are kept in config
 * columns, each typed on a page of Connections: the page (PayPal Express
 * Checkout on PayPal's, beside PayPal Checkout), the name, the card's switch
 * that offers it, the card's anchor, and its keys as in
 * pg_payment_gateway_connections(); an 'optional' key is not needed to
 * connect. Its Transaction Type and Mode stay on the card.
 *
 * @return array id => definition
 */
function pg_payment_method_connections()
{
    return array(
        'paypal_express' => array('page' => 'paypal', 'label' => 'PayPal Express Checkout', 'switch' => 'ecommerce_paypal_express_checkout', 'card' => 'pgset-payments', 'fields' => array(
            'ecommerce_paypal_express_checkout_api_username'  => array('label' => lang('API Username'), 'kind' => 'text', 'width' => 100),
            'ecommerce_paypal_express_checkout_api_password'  => array('label' => lang('API Password'), 'kind' => 'sealed', 'width' => 100),
            'ecommerce_paypal_express_checkout_api_signature' => array('label' => lang('API Signature'), 'kind' => 'masked', 'width' => 100),
        )),
        'givex' => array('page' => 'givex', 'label' => 'Givex', 'switch' => 'ecommerce_givex', 'card' => 'pgset-giftcards', 'fields' => array(
            'ecommerce_givex_primary_hostname'   => array('label' => lang('Primary Hostname'), 'kind' => 'text', 'width' => 100),
            'ecommerce_givex_secondary_hostname' => array('label' => lang('Secondary Hostname'), 'kind' => 'text', 'width' => 100, 'optional' => true),
            'ecommerce_givex_user_id'            => array('label' => lang('User ID'), 'kind' => 'text', 'width' => 100),
            'ecommerce_givex_password'           => array('label' => lang('Password'), 'kind' => 'masked', 'width' => 100),
        )),
    );
}

/**
 * The service whose config keys a page of Connections holds. Pure.
 *
 * @param string $page page key
 * @return string id of pg_payment_method_connections(), '' for none
 */
function pg_payment_method_connection_for_page($page)
{
    foreach (pg_payment_method_connections() as $id => $definition) {
        if ($definition['page'] === (string) $page) {
            return $id;
        }
    }

    return '';
}

/**
 * Every config column those pages write; the card no longer draws or
 * writes them. Pure.
 *
 * @return array column names
 */
function pg_payment_method_connection_columns()
{
    $columns = array();

    foreach (pg_payment_method_connections() as $definition) {
        $columns = array_merge($columns, array_keys($definition['fields']));
    }

    return $columns;
}

/**
 * What a save on the page writes: as pg_payment_gateway_keys_decide(), and
 * Givex's password is kept only for the hostnames it was saved for, since
 * every Givex request carries it. Pure.
 *
 * @param string $id         id of pg_payment_method_connections()
 * @param array  $definition its entry
 * @param array  $post       the page's form
 * @param array  $stored     column => config value
 * @param string $key        the site's ENCRYPTION_KEY
 * @return array 'values', 'marks'
 */
function pg_payment_method_keys_decide($id, $definition, $post, $stored, $key)
{
    $decision = pg_payment_gateway_keys_decide($definition, $post, $stored, $key);

    if (($id !== 'givex') || $decision['marks']) {
        return $decision;
    }

    $posted = function ($column) use ($post) {
        return (isset($post[$column]) && is_string($post[$column])) ? $post[$column] : '';
    };

    $password = pg_givex_password_for_save($posted('ecommerce_givex_password'), isset($stored['ecommerce_givex_password']) ? (string) $stored['ecommerce_givex_password'] : '',
        array(isset($stored['ecommerce_givex_primary_hostname']) ? (string) $stored['ecommerce_givex_primary_hostname'] : '', isset($stored['ecommerce_givex_secondary_hostname']) ? (string) $stored['ecommerce_givex_secondary_hostname'] : ''),
        array($posted('ecommerce_givex_primary_hostname'), $posted('ecommerce_givex_secondary_hostname')));

    if ($password['refused']) {
        return array('values' => array(), 'marks' => array('ecommerce_givex_password' => lang('The Givex hostname changed. Enter the password again.')));
    }

    unset($decision['values']['ecommerce_givex_password']);

    if ($password['value'] !== (isset($stored['ecommerce_givex_password']) ? (string) $stored['ecommerce_givex_password'] : '')) {
        $decision['values']['ecommerce_givex_password'] = $password['value'];
    }

    return $decision;
}

/**
 * The mark on the card's switch when PayPal Express Checkout or Givex is
 * newly switched on while its keys are missing on its page of Connections.
 * A switch already on is never refused. Pure.
 *
 * @param string $id     id of pg_payment_method_connections()
 * @param bool   $on     the posted switch
 * @param bool   $was_on the stored switch
 * @param array  $stored column => config value
 * @return string '' or the message
 */
function pg_payment_method_choice_refusal($id, $on, $was_on, $stored)
{
    $definitions = pg_payment_method_connections();

    if (!$on || $was_on || !isset($definitions[$id]) || pg_payment_gateway_connected($definitions[$id], $stored)) {
        return '';
    }

    return lang(array('string' => 'Set up the {var:1} keys on its page of Connections first.', 'vars' => array(h($definitions[$id]['label']))));
}

/**
 * The line under a payment method's connection on the card: where its keys
 * are, or what their absence means: a method already on is not offered at
 * the checkout, one that is off cannot be switched on. Pure but for lang().
 *
 * @param bool $connected
 * @param bool $on        the stored switch
 * @return string
 */
function pg_payment_method_connection_line($connected, $on)
{
    if ($connected) {
        return lang('The keys are kept on its page of Connections.');
    }

    return $on
        ? lang('It is switched on, but the checkout does not offer it, because its keys are missing or cannot be read. Enter them on its page of Connections.')
        : lang('The keys are missing, so this payment method cannot be switched on. Enter them on its page of Connections.');
}

/**
 * Its connection on the card, in the switch's box. Pure.
 *
 * @param string $id       id of pg_payment_method_connections()
 * @param array  $stored   column => config value
 * @param bool   $readable the checkout can read the keys stored
 * @return string HTML
 */
function pg_payment_method_connection_html($id, $stored, $readable = true)
{
    $definitions = pg_payment_method_connections();
    $connected = $readable && pg_payment_gateway_connected($definitions[$id], $stored);

    return pg_payment_connection_block_html('pgsub-payment-' . $id . '-connection', $definitions[$id]['label'], $connected,
        pg_payment_method_connection_line($connected, !empty($stored[$definitions[$id]['switch']])),
        pg_payment_gateway_connections_url($definitions[$id]['page']));
}

/**
 * Pay with iyzico's connection on the card. It pays with the keys on
 * iyzico's page, the card gateway's, and can be switched on before them.
 * Pure but for lang().
 *
 * @param array $stored   column => config value (pg_payment_gateway_connection_stored())
 * @param bool  $on       the stored switch
 * @param bool  $readable the checkout can read the keys stored
 * @return string HTML
 */
function pg_payment_pay_with_iyzico_connection_html($stored, $on, $readable = true)
{
    $connected = $readable && pg_payment_gateway_connected(pg_payment_gateway_connections()['iyzico'], $stored);

    return pg_payment_connection_block_html('pgsub-payment-pay_with_iyzico-connection', lang('Pay with iyzico'), $connected,
        ($connected || $on)
            ? pg_payment_method_connection_line($connected, $on)
            : lang('The keys are missing. Enter them on its page of Connections before you switch this payment method on.'),
        pg_payment_gateway_connections_url('iyzico'));
}

/**
 * The stored keys and switches of those services.
 *
 * @return array column => config value
 */
function pg_payment_method_connection_stored()
{
    $switches = array();

    foreach (pg_payment_method_connections() as $definition) {
        $switches[] = $definition['switch'];
    }

    $row = db_item("SELECT " . implode(', ', array_merge(pg_payment_method_connection_columns(), $switches)) . " FROM config LIMIT 1");

    return is_array($row) ? $row : array();
}

/**
 * Whether PayPal Express Checkout or Givex is offered: switched on with its
 * keys stored.
 *
 * @param string $id id of pg_payment_method_connections()
 * @return bool
 */
function pg_payment_method_ready($id)
{
    $definitions = pg_payment_method_connections();

    if (!isset($definitions[$id])) {
        return false;
    }

    $stored = pg_payment_method_connection_stored();

    return !empty($stored[$definitions[$id]['switch']]) && pg_payment_gateway_connected($definitions[$id], $stored);
}

/**
 * What the keys on a payment service's page of Connections are for: a card
 * gateway's card payments (and Pay with iyzico, with the same keys), a
 * payment method of its own, or both of PayPal's.
 *
 * @param string $page page key
 * @return array list of 'id' (the gateway, driver or method), 'label' (its
 *               name), 'gateway' (it takes the cards as the payment
 *               gateway), 'keys' (every required key is stored), 'on' (it is
 *               chosen or switched on), 'chosen' and 'cards' (a gateway's:
 *               it is the one chosen, the card method is on), 'card' (the
 *               Ecommerce card where that is set)
 */
function pg_payment_connection_uses($page)
{
    $page = (string) $page;
    $cards = defined('ECOMMERCE_CREDIT_DEBIT_CARD') && ECOMMERCE_CREDIT_DEBIT_CARD;
    $gateway = defined('ECOMMERCE_PAYMENT_GATEWAY') ? (string) ECOMMERCE_PAYMENT_GATEWAY : '';
    $uses = array();

    $gateway_use = function ($id, $definition, $keys) use ($cards, $gateway) {
        $chosen = ($gateway === $definition['gateway']);

        return array('id' => $id, 'label' => $definition['label'], 'gateway' => true, 'keys' => $keys, 'on' => $cards && $chosen, 'chosen' => $chosen, 'cards' => $cards, 'card' => 'pgset-payments');
    };
    $method_use = function ($id, $label, $keys, $on, $card) {
        return array('id' => $id, 'label' => $label, 'gateway' => false, 'keys' => $keys, 'on' => $on, 'chosen' => $on, 'cards' => true, 'card' => $card);
    };

    $gateways = pg_payment_gateway_connections();

    if (isset($gateways[$page])) {
        $keys = pg_payment_gateway_connected($gateways[$page], pg_payment_gateway_connection_stored());
        $uses[] = $gateway_use($page, $gateways[$page], $keys);

        if ($page === 'iyzico') {
            $uses[] = $method_use('pay_with_iyzico', lang('Pay with iyzico'), $keys, pg_payment_builtin_offered('Pay With Iyzico', null, false), 'pgset-payments');
        }
    }

    if (pg_payment_driver_has_page($page)) {
        $definition = pg_payment_driver($page);
        $settings = pg_payment_settings($page);
        $keys = pg_payment_driver_keys_complete(pg_payment_fields($page), $settings);
        $uses[] = ($definition['kind'] === 'card')
            ? $gateway_use($page, $definition, $keys)
            : $method_use($page, $definition['label'], $keys, !empty($settings['enabled']), 'pgset-payments');
    }

    $method = pg_payment_method_connection_for_page($page);

    if ($method !== '') {
        $definition = pg_payment_method_connections()[$method];
        $stored = pg_payment_method_connection_stored();
        $uses[] = $method_use($method, $definition['label'], pg_payment_gateway_connected($definition, $stored), !empty($stored[$definition['switch']]), $definition['card']);
    }

    return $uses;
}

/**
 * The state those uses give together: 'connected' while one takes payments
 * with its keys, 'unused' while keys are complete and none does, else
 * 'not_connected'. Pure.
 *
 * @param array $uses pg_payment_connection_uses(), or one of them in a list
 * @return string
 */
function pg_payment_uses_state($uses)
{
    $state = 'not_connected';

    foreach ($uses as $use) {
        if (!$use['keys']) {
            continue;
        }

        if ($use['on']) {
            return 'connected';
        }

        $state = 'unused';
    }

    return $state;
}

/**
 * What to do next with keys that are saved and not in use: a gateway is
 * chosen as the payment gateway (with the card method on), a payment method
 * of its own is switched on, each on its card of Site Settings › Ecommerce,
 * which the sentence links to. Pure but for lang().
 *
 * @param array    $use  one of pg_payment_connection_uses()
 * @param callable $link gives the link's HTML from a card's anchor and the
 *                       text of its place
 * @return string HTML
 */
function pg_payment_use_next_html($use, $link)
{
    $label = h($use['label']);
    $place = lang('Site Settings') . ' › ' . lang('Ecommerce') . ' › ' . (($use['card'] === 'pgset-giftcards') ? lang('Gift cards') : lang('Payment Methods'));
    $place = call_user_func($link, $use['card'], $place);

    if (!$use['gateway']) {
        return lang(array('string' => 'Switch on {var:1} in {var:2} to offer it at checkout.', 'vars' => array($label, $place)));
    }

    if ($use['cards']) {
        return lang(array('string' => 'Choose {var:1} as the payment gateway in {var:2} to take card payments.', 'vars' => array($label, $place)));
    }

    return $use['chosen']
        ? lang(array('string' => 'Switch on Cards in {var:1} to take card payments.', 'vars' => array($place)))
        : lang(array('string' => 'Switch on Cards and choose {var:1} as the payment gateway in {var:2} to take card payments.', 'vars' => array($label, $place)));
}

/**
 * The next steps of a page whose keys are saved and not in use, one for
 * each set of keys complete there; none while one of them takes payments.
 * With $only, that part's alone (its keys were just saved). Pay with iyzico
 * asks for nothing of its own: its keys are the gateway's. Pure but for
 * lang().
 *
 * @param array    $uses pg_payment_connection_uses()
 * @param callable $link as in pg_payment_use_next_html()
 * @param string   $only '' or the 'id' of one use
 * @return array list of HTML sentences
 */
function pg_payment_uses_next($uses, $link, $only = '')
{
    if ($only !== '') {
        $uses = array_filter($uses, function ($use) use ($only) {
            return $use['id'] === $only;
        });
    }

    if (pg_payment_uses_state($uses) !== 'unused') {
        return array();
    }

    $next = array();

    foreach ($uses as $use) {
        if ($use['keys'] && ($use['id'] !== 'pay_with_iyzico')) {
            $next[] = pg_payment_use_next_html($use, $link);
        }
    }

    return $next;
}

/**
 * Whether a payment page's keys are saved and not in use. The registry's
 * second reader for its row, asked when the first says it takes no payments.
 *
 * @param string $page page key
 * @return bool
 */
function pg_payment_connection_unused($page)
{
    return pg_payment_uses_state(pg_payment_connection_uses($page)) === 'unused';
}

/**
 * The registry's state reader for iyzico: its keys take the card payments or
 * are offered as Pay with iyzico, which needs no chosen gateway.
 *
 * @return bool
 */
function pg_payment_iyzico_connection_ready()
{
    return pg_payment_uses_state(pg_payment_connection_uses('iyzico')) === 'connected';
}

/**
 * The registry's state reader for Stripe, PayPal, PayTR and Givex: what the
 * page holds takes payments (on PayPal's page either PayPal Checkout or
 * PayPal Express Checkout).
 *
 * @param string $page page key
 * @return bool
 */
function pg_payment_connection_ready($page)
{
    $method = pg_payment_method_connection_for_page($page);

    return (pg_payment_driver_has_page($page) && pg_payment_driver_ready($page))
        || (($method !== '') && pg_payment_method_ready($method));
}
