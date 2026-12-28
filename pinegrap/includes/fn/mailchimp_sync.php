<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Pure helpers of the MailChimp sync that the general job runs (mailchimp.php).
 * MailChimp answers a list (store products, merge fields) one page at a time
 * and never more than 1,000 rows a page, so a list is read with an offset
 * until its total_items is reached.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/** The most rows MailChimp gives in one page of a list. */
const PG_MAILCHIMP_PAGE_SIZE = 1000;

/**
 * The path of one page of a MailChimp list.
 *
 * @param string $path the list's path, with or without a query string
 * @param int $offset rows to skip
 * @return string
 */
function pg_mailchimp_page_path($path, $offset)
{
    $path = (string) $path;

    return $path . ((strpos($path, '?') === false) ? '?' : '&')
        . 'count=' . PG_MAILCHIMP_PAGE_SIZE . '&offset=' . max(0, (int) $offset);
}

/**
 * The offset of the next page of a MailChimp list, or null when the page just
 * read was the last one.
 *
 * @param mixed $answer the decoded answer of the page
 * @param string $list_key the answer's key that holds the rows ("products")
 * @param int $offset the offset the page was read at
 * @return int|null
 */
function pg_mailchimp_next_offset($answer, $list_key, $offset)
{
    if (!is_array($answer) || !isset($answer[$list_key]) || !is_array($answer[$list_key])) {
        return null;
    }

    $rows = count($answer[$list_key]);

    if ($rows === 0) {
        return null;
    }

    $next = (int) $offset + $rows;

    if (isset($answer['total_items'])) {
        return ($next < (int) $answer['total_items']) ? $next : null;
    }

    // Without a total, only a full page can have one after it.
    return ($rows >= PG_MAILCHIMP_PAGE_SIZE) ? $next : null;
}

/**
 * The title of a MailChimp product or variant: the short description, or the
 * product name when that is empty. MailChimp refuses a product or variant
 * without a title.
 *
 * @param mixed $short_description
 * @param mixed $name
 * @return string
 */
function pg_mailchimp_title($short_description, $name)
{
    $short_description = trim((string) $short_description);

    return ($short_description !== '') ? $short_description : (string) $name;
}

/**
 * The opt_in_status an order reports to MailChimp: true only when the order's
 * own opt-in box was ticked and the address's newest contact is not opted
 * out. A contact made without the opt-in question starts opted in, so it
 * never makes an unticked order subscribed; a later opt-out on the site still
 * wins over a ticked box.
 *
 * @param mixed $order_opt_in orders.opt_in
 * @param mixed $contact the address's newest contacts row (with opt_in), or null when there is none
 * @return bool
 */
function pg_mailchimp_opt_in_status($order_opt_in, $contact)
{
    if (!$order_opt_in) {
        return false;
    }

    if (is_array($contact) && array_key_exists('opt_in', $contact) && !$contact['opt_in']) {
        return false;
    }

    return true;
}

/**
 * The orders the sync sends and counts in a customer's totals: placed ones.
 * A cancelled order is no purchase, as in the other feeds of placed orders;
 * one restored later is sent then. Pure.
 *
 * @return string SQL condition on orders.status
 */
function pg_mailchimp_order_status_sql()
{
    return "orders.status IN ('complete', 'exported')";
}

/**
 * Whether an order's customer can be sent: MailChimp knows a customer by the
 * address, so orders without one would all be one customer, whom it refuses.
 * An erased person's order has none either. Pure.
 *
 * @param mixed $email_address the account's address, else the order's
 * @return bool
 */
function pg_mailchimp_customer_sendable($email_address)
{
    return is_scalar($email_address) && (trim(pg_privacy_shown_address($email_address)) !== '');
}

/**
 * A counter sale as its buyer's order: the order itself keeps a name and a
 * phone alone, so the e-mail address and the place are the contact's (the
 * business address, else the home one). Without a contact or its address
 * there is nobody to name and the order is not posted. Nobody was asked at
 * the till whether they want e-mails, and orders.opt_in starts at 1, so the
 * sale never subscribes. Pure.
 *
 * @param array $order   the orders row the sync reads
 * @param mixed $contact the order's contacts row, null for a walk-in sale
 * @return array the row with billing_* and opt_in of the buyer
 */
function pg_mailchimp_counter_sale_buyer(array $order, $contact)
{
    $contact = is_array($contact) ? $contact : array();
    $text = function ($name) use ($contact) {
        return trim((string) ($contact[$name] ?? ''));
    };
    $order['opt_in'] = 0;
    $order['billing_email_address'] = $text('email_address');

    foreach (array('first_name', 'last_name') as $name) {
        if (trim((string) ($order['billing_' . $name] ?? '')) === '') {
            $order['billing_' . $name] = $text($name);
        }
    }

    // One whole address, never a city of one and a country of the other.
    $place = 'home_';

    foreach (array('city', 'state', 'zip_code', 'country') as $name) {
        if ($text('business_' . $name) !== '') {
            $place = 'business_';
        }
    }

    foreach (array('city', 'state', 'zip_code', 'country') as $name) {
        $order['billing_' . $name] = $text($place . $name);
    }

    return $order;
}

/**
 * The country of an address the countries table does not know: a code
 * goes as the code, a name (a contact's address may keep one) as the name, and
 * nothing when it is empty. Pure.
 *
 * @param mixed $country
 * @return array country_code or country, or empty
 */
function pg_mailchimp_country_unknown($country)
{
    $country = trim((string) $country);

    if ($country === '') {
        return array();
    }

    return array((strlen($country) <= 3) ? 'country_code' : 'country' => $country);
}

/**
 * Whether MailChimp refused one product, group or variant (400): the row is
 * passed over and the run goes on. A refused key, a server error or a
 * timeout is no answer about the row and stops the run. Pure.
 *
 * @param mixed $response of mailchimp_request()
 * @return bool
 */
function pg_mailchimp_row_refused($response)
{
    return is_array($response)
        && isset($response['status'], $response['mailchimp_response']['status'])
        && ($response['status'] === 'error')
        && ((int) $response['mailchimp_response']['status'] === 400);
}

/**
 * The method and the body of a mailchimp_request() request: a request
 * without a method is a GET without a body. Pure.
 *
 * @param array $request
 * @return array [method, data]
 */
function pg_mailchimp_request_method_data(array $request)
{
    return array(
        isset($request['method']) ? (string) $request['method'] : 'get',
        isset($request['data']) ? $request['data'] : null,
    );
}

/**
 * A member's SELF_GIFT merge field, upper-cased, '' when the answer has none.
 * Pure.
 *
 * @param mixed $member the member as MailChimp answered it
 * @return string
 */
function pg_mailchimp_self_gift($member)
{
    if (!is_array($member) || !isset($member['merge_fields']['SELF_GIFT']) || !is_scalar($member['merge_fields']['SELF_GIFT'])) {
        return '';
    }

    return mb_strtoupper((string) $member['merge_fields']['SELF_GIFT']);
}
