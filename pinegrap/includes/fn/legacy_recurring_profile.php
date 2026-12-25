<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The recurring profile an older payment gateway (Authorize.Net,
 * ClearCommerce, First Data, PayPal Payflow Pro, PayPal Payments Pro, Sage)
 * is asked for once an order is paid: what its answer says, and what the store
 * is told, in the site log and by e-mail, when no profile came of it. The
 * order stands either way. The words hold no card number, security code,
 * password or key, whatever the gateway sends back.
 *
 * Loaded where it is needed (require_once), not by functions.php.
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
 * The text of an XML element in an answer. Pure.
 *
 * @param string $answer
 * @param string $name
 * @return string|null null when the answer has no such element
 */
function pg_recurring_profile_element($answer, $name)
{
    if (preg_match('/<' . preg_quote($name, '/') . '(?:\s[^>]*)?>(.*?)<\/' . preg_quote($name, '/') . '>/is', $answer, $matches) !== 1) {
        return null;
    }

    return trim(html_entity_decode($matches[1], ENT_QUOTES, 'UTF-8'));
}

/**
 * What a gateway answered to the request for a recurring profile. Pure.
 *
 *   made     the profile is there
 *   refused  the gateway said no, or a step before the profile's own failed
 *   unclear  no answer, or one that cannot be read: the profile may be there
 *
 * @param string            $gateway the Payment Gateway value
 * @param string|array|null|false $answer the body; an array from the pfpro
 *                                   extension; false or null for none
 * @param string            $element Sage only: the element this step answers
 *                                   with; RECURRING_ID is the profile's own
 * @return array state, words (the gateway's own, not cleaned:
 *               pg_recurring_profile_clean()), profile_id (PayPal Payments Pro)
 */
function pg_recurring_profile_answer($gateway, $answer, $element = 'RECURRING_ID')
{
    $result = array('state' => 'unclear', 'words' => '', 'profile_id' => '');
    $text = is_array($answer) ? '' : trim((string) $answer);

    switch ($gateway) {
        case 'PayPal Payflow Pro':
        case 'PayPal Payments Pro':
            $values = is_array($answer) ? $answer : array();

            if (!is_array($answer)) {
                parse_str($text, $values);
            }

            $value = function ($name) use ($values) {
                return (isset($values[$name]) && is_scalar($values[$name])) ? trim((string) $values[$name]) : '';
            };

            if ($gateway === 'PayPal Payflow Pro') {
                $known = $value('RESULT') !== '';
                $made = $value('RESULT') === '0';
                $result['words'] = $value('RESPMSG');
            } else {
                $result['profile_id'] = $value('PROFILEID');
                $known = $value('ACK') . $value('L_ERRORCODE0') . $result['profile_id'] !== '';
                $made = $result['profile_id'] !== '';
                $result['words'] = ($value('L_LONGMESSAGE0') !== '') ? $value('L_LONGMESSAGE0') : $value('L_SHORTMESSAGE0');
            }

            if ($known) {
                $result['state'] = $made ? 'made' : 'refused';
            }

            break;

        case 'Authorize.Net':
            // The answer comes with its HTTP headers in front.
            $text = (string) strstr($text, '<') ?: $text;
            $code = (string) pg_recurring_profile_element($text, 'resultCode');
            $result['words'] = (string) pg_recurring_profile_element($text, 'text');

            if ($code !== '') {
                $result['state'] = (strcasecmp($code, 'Ok') === 0) ? 'made' : 'refused';
            }

            break;

        case 'ClearCommerce':
            $code = (string) pg_recurring_profile_element($text, 'CcErrCode');
            $said = (string) pg_recurring_profile_element($text, 'Text');
            $result['words'] = ($code !== '') ? (string) pg_recurring_profile_element($text, 'CcReturnMsg') : $said;

            if ($code . $said !== '') {
                $result['state'] = ($code === '1') ? 'made' : 'refused';
            }

            break;

        case 'First Data Global Gateway':
            $approved = strtoupper((string) pg_recurring_profile_element($text, 'r_approved'));
            $error = (string) pg_recurring_profile_element($text, 'r_error');
            $result['words'] = ($error !== '') ? $error : (string) pg_recurring_profile_element($text, 'r_message');

            if (in_array($approved, array('APPROVED', 'SUBMITTED'), true)) {
                $result['state'] = 'made';
            } elseif (($error !== '') || in_array($approved, array('DECLINED', 'FRAUD', 'DUPLICATE', 'BLOCKED'), true)) {
                $result['state'] = 'refused';
            } elseif ($approved !== '') {
                $result['words'] = trim($approved . ' ' . $result['words']);
            }

            break;

        case 'Sage':
            if ((string) pg_recurring_profile_element($text, $element) !== '') {
                $result['state'] = 'made';
            } elseif (($element !== 'RECURRING_ID') || ((strpos($text, '<') === 0) && (stripos($text, '<html') === false) && (stripos($text, '<!doctype html') === false))) {
                $result['state'] = 'refused';
                $said = (string) pg_recurring_profile_element($text, 'MESSAGE');
                // A step before the profile's own is named: its customer, group or schedule.
                $result['words'] = ($element === 'RECURRING_ID') ? $said
                    : rtrim('CREATE_RECURRING_' . str_replace('_ID', '', $element) . ': ' . (($said !== '') ? $said : $text), ': ');
            }

            break;
    }

    // An answer that says nothing where its words are expected is told as it came.
    if (($result['state'] !== 'made') && ($result['words'] === '')) {
        $result['words'] = is_array($answer) ? '' : $text;
    }

    return $result;
}

/**
 * A gateway's text without the card and the store's keys, in one short line:
 * the given secrets in the forms a request carries them, every run of digits
 * as long as a card number, the values of the fields a request names its
 * secrets with, and all markup are taken out. Pure.
 *
 * @param string $text
 * @param array  $secrets
 * @return string at most 300 characters and an ellipsis
 */
function pg_recurring_profile_clean($text, array $secrets)
{
    // Invalid bytes would make every pattern below give up.
    $text = mb_convert_encoding((string) $text, 'UTF-8', 'UTF-8');
    $forms = array();

    foreach ($secrets as $secret) {
        $secret = trim((string) $secret);

        if (mb_strlen($secret) < 3) {
            continue;
        }

        foreach (array($secret, urlencode($secret), rawurlencode($secret), h($secret), str_replace('"', '', $secret)) as $form) {
            $forms[$form] = mb_strlen($form);
        }
    }

    arsort($forms);

    $take = function ($text) use ($forms) {
        foreach (array_keys($forms) as $form) {
            $form = (string) $form;
            // A security code is a short number: only where it stands alone.
            $pattern = preg_quote($form, '/');
            $pattern = (ctype_digit($form) && (strlen($form) < 5)) ? '(?<!\d)' . $pattern . '(?!\d)' : $pattern;
            $text = (string) preg_replace('/' . $pattern . '/iu', '***', $text);
        }

        return (string) preg_replace('/(?<!\d)\d(?:(?:[ \-+.]|%20)?\d){12,}/', '***', $text);
    };

    $names = 'acct|account|card_?number|c_cardnumber|number|cvv2?|cvc2?|cvv2val|cvmvalue|expdate|expires|expirationdate|cardexpmonth|cardexpyear|card_exp_month|card_exp_year|pwd|password|signature|user|m_id|m_key|name|transactionkey';

    $text = $take($text);
    $text = (string) preg_replace('/<(' . $names . ')(\s[^>]*)?>.*?<\/\1>/isu', ' ', $text);
    $text = (string) preg_replace('/\b(' . $names . ')(\[\d+\])?\s*=\s*[^&\s<]+/iu', '$1=***', $text);
    $text = html_entity_decode(strip_tags(str_replace('<', ' <', $text)), ENT_QUOTES, 'UTF-8');
    $text = trim((string) preg_replace('/\s+/u', ' ', $take($text)));

    return (mb_strlen($text) > 300) ? mb_substr($text, 0, 300) . '...' : $text;
}

/**
 * What the store is told about a profile that was not made, or that may not
 * have been, in the software's language. Pure but for lang().
 *
 * @param string     $gateway      the Payment Gateway value
 * @param string|int $order_number
 * @param string     $product      the line's product
 * @param array      $answer       pg_recurring_profile_answer(), not 'made'
 * @param array      $secrets      pg_recurring_profile_secrets()
 * @param int        $curl_errno   0 for none
 * @param string     $curl_error
 * @return string
 */
function pg_recurring_profile_message($gateway, $order_number, $product, array $answer, array $secrets, $curl_errno = 0, $curl_error = '')
{
    $vars = array((string) $order_number, (string) $product, (string) $gateway);
    $parts = array();

    if ($answer['state'] === 'refused') {
        $parts[] = pg_log_lang(array('string' => '{var:3} made no recurring profile for {var:2} in order number {var:1}, so the subscription will not renew. The recurring profile will need to be set up by hand in the control panel of {var:3}. The order was still accepted.', 'vars' => $vars));
    } else {
        $parts[] = pg_log_lang(array('string' => 'It is not known whether {var:3} made the recurring profile for {var:2} in order number {var:1}: no answer came, or one that cannot be read. Please look in the control panel of {var:3} first; if the profile is not there, it will need to be set up by hand. The order was still accepted.', 'vars' => $vars));
    }

    $words = pg_recurring_profile_clean($answer['words'], $secrets);

    if ($words !== '') {
        $parts[] = pg_log_lang(array('string' => 'Error message from payment gateway: {var:1}', 'vars' => array($words)));
    }

    if ($curl_errno) {
        $parts[] = pg_log_lang(array('string' => 'cURL Error Number: {var:1}. cURL Error Message: {var:2}.', 'vars' => array((int) $curl_errno, pg_recurring_profile_clean($curl_error, $secrets))));
    }

    $parts[] = pg_log_lang(array('string' => 'The order keeps only the last four digits of the card, so please ask the customer for the card.'));

    return implode(' ', $parts);
}

/**
 * What a request for a profile holds that no log and no e-mail may.
 *
 * @param string $card_number
 * @param string $verification_number
 * @return array
 */
function pg_recurring_profile_secrets($card_number, $verification_number)
{
    $secrets = array((string) $card_number, (string) $verification_number);

    foreach (array(
        'ECOMMERCE_AUTHORIZENET_API_LOGIN_ID', 'ECOMMERCE_AUTHORIZENET_TRANSACTION_KEY',
        'ECOMMERCE_CLEARCOMMERCE_USER_ID', 'ECOMMERCE_CLEARCOMMERCE_PASSWORD', 'ECOMMERCE_CLEARCOMMERCE_CLIENT_ID',
        'ECOMMERCE_FIRST_DATA_GLOBAL_GATEWAY_STORE_NUMBER', 'ECOMMERCE_FIRST_DATA_GLOBAL_GATEWAY_PEM_FILE_NAME',
        'ECOMMERCE_PAYPAL_PAYFLOW_PRO_MERCHANT_LOGIN', 'ECOMMERCE_PAYPAL_PAYFLOW_PRO_USER', 'ECOMMERCE_PAYPAL_PAYFLOW_PRO_PASSWORD',
        'ECOMMERCE_PAYPAL_PAYMENTS_PRO_API_USERNAME', 'ECOMMERCE_PAYPAL_PAYMENTS_PRO_API_PASSWORD', 'ECOMMERCE_PAYPAL_PAYMENTS_PRO_API_SIGNATURE',
        'ECOMMERCE_SAGE_MERCHANT_ID', 'ECOMMERCE_SAGE_MERCHANT_KEY',
    ) as $name) {
        if (defined($name)) {
            $secrets[] = (string) constant($name);
        }
    }

    return $secrets;
}

/**
 * Tells the store that a paid order's line has no recurring profile, or that
 * it may have none: one line in the site log and one e-mail.
 *
 * @param int    $order_id
 * @param string $message pg_recurring_profile_message()
 * @return void
 */
function pg_recurring_profile_tell($order_id, $message)
{
    log_activity($message, $_SESSION['sessionusername'] ?? '');

    email(array(
        'to' => ECOMMERCE_EMAIL_ADDRESS,
        'from_name' => ORGANIZATION_NAME,
        'from_email_address' => EMAIL_ADDRESS,
        'subject' => pg_log_lang(array('string' => 'Recurring profile error')),
        'body' => $message,
        'source' => 'order:' . (int) $order_id,
        'queue' => true));
}
