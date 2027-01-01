<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Contact groups filled by rules (2026.11.0, 11.0.155): a group of kind
 * 'dynamic' keeps its rules in contact_groups.rules (JSON) and its members
 * are the contacts the rules select. This module holds the rule model: the
 * catalogue of conditions, the one shape a stored rule set is cleaned to,
 * and the pure builder that turns a rule set into one SELECT of contact ids.
 *
 * A rule set is {match: 'all'|'any', conditions: [...]}; a condition is
 * {key, op, value[, field][, days]} or, one level deep only, a nested
 * {match, conditions}. Every condition compiles to one predicate on
 * contacts.id (a column test or an IN / NOT IN sub-query on the table its
 * family reads); every value is a ? placeholder bound by db_q(), never text
 * written into the SQL. A rule set with no condition selects nobody.
 *
 * Visit conditions reach a contact only through the order a visit made
 * (visitors.order_id) and always within a window of days on the indexed
 * start_timestamp, so no per-contact scan of the raw visitor rows is made.
 *
 * Every reader asks pg_audience_ready() first: files land before the
 * upgrade adds the columns.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// Bounds of a cleaned rule set.
define('PG_AUDIENCE_MAX_CONDITIONS', 20);
define('PG_AUDIENCE_MAX_TEXT', 100);
define('PG_AUDIENCE_MAX_DAYS', 3650);
define('PG_AUDIENCE_MAX_NUMBER', 2000000000);

/**
 * Whether the upgrade has added the rule columns.
 *
 * @return bool
 */
function pg_audience_ready()
{
    return function_exists('pg_schema_has')
        && pg_schema_has('contact_groups', 'kind')
        && pg_schema_has('contact_groups', 'rules')
        && pg_schema_has('contacts_contact_groups_xref', 'source');
}

/**
 * The site's name for a contact's membership number, for a panel list. A new
 * site is set up with the English "Member ID" in its settings: that one, or
 * none, is said in the panel's language. Pure but for the translation.
 *
 * @param mixed $label MEMBER_ID_LABEL
 * @return string
 */
function pg_member_id_label($label)
{
    $label = is_string($label) ? trim($label) : '';

    return (($label === '') || ($label === 'Member ID')) ? lang('Member ID') : $label;
}

/**
 * The contact columns the "Contact field" condition may read, named as the
 * contact form names them: contacts.title is the job title, member_id
 * carries the site's own member ID label.
 *
 * @return array column => label
 */
function pg_audience_contact_fields()
{
    return array(
        'company' => lang('Company'),
        'title' => lang('Job Title'),
        'department' => lang('Department'),
        'business_state' => lang('Business State'),
        'home_state' => lang('Home State'),
        'business_zip_code' => lang('Business Zip Code'),
        'home_zip_code' => lang('Home Zip Code'),
        'salutation' => lang('Salutation'),
        'website' => lang('Website'),
        'member_id' => pg_member_id_label(defined('MEMBER_ID_LABEL') ? MEMBER_ID_LABEL : ''),
    );
}

/**
 * The consent answers a "Consent" condition may ask about, as
 * channel:purpose of consent_log (the cookie channel is a visitor's, not a
 * contact's, and stays out).
 *
 * @return array channel:purpose => label
 */
function pg_audience_consents()
{
    return array(
        'email:marketing' => lang('E-mail marketing'),
        'sms:marketing' => lang('SMS marketing'),
        'call:marketing' => lang('Call marketing'),
        'contract:kvkk' => lang('KVKK consent'),
        'contract:preinfo' => lang('Pre-information form'),
        'contract:contract' => lang('Distance sales contract'),
    );
}

/**
 * The consents of pg_audience_consents() only a checkout asks for.
 *
 * @return string[]
 */
function pg_audience_shop_consents()
{
    return array('contract:preinfo', 'contract:contract');
}

/**
 * The operators, by name.
 *
 * @return array op => label
 */
function pg_audience_operators()
{
    return array(
        'eq' => lang('is'),
        'neq' => lang('is not'),
        'contains' => lang('contains'),
        'empty' => lang('is empty'),
        'not_empty' => lang('is not empty'),
        'gte' => lang('at least'),
        'lte' => lang('at most'),
        'within' => lang('in the last (days)'),
        'not_within' => lang('not in the last (days)'),
        'yes' => lang('yes'),
        'no' => lang('no'),
        'granted' => lang('given'),
        'not_granted' => lang('not given'),
        'member' => lang('is a member'),
        'active' => lang('is an active member'),
        'expired' => lang('membership expired'),
        'expiring' => lang('membership ends within (days)'),
        'not_member' => lang('is not a member'),
        'in' => lang('is in'),
        'not_in' => lang('is not in'),
    );
}

/**
 * The catalogue of conditions: per key its label, family, the operators it
 * takes, the kind of value ('text', 'number', 'money', 'days', 'none',
 * 'product', 'product_group', 'folder', 'contact_group', 'form', 'form_field',
 * 'consent', 'status', 'stage', 'band', 'booking_service') and the table it
 * reads. 'window' marks a condition that also takes days (a visit window,
 * required); 'service' one that may name one bookable service (left out, any);
 * the family 'bookings' needs bookings switched on; 'shop' one only the shop
 * feeds (a visit reaches a contact through the order it made, a product group
 * becomes an interest on a catalogue page).
 *
 * @return array
 */
function pg_audience_conditions()
{
    return array(
        'country' => array('label' => lang('Country'), 'family' => 'contact', 'ops' => array('eq', 'neq'), 'value' => 'text', 'table' => 'contacts'),
        'city' => array('label' => lang('City'), 'family' => 'contact', 'ops' => array('eq', 'neq'), 'value' => 'text', 'table' => 'contacts'),
        'lead_source' => array('label' => lang('Lead Source'), 'family' => 'contact', 'ops' => array('eq', 'neq', 'contains', 'empty', 'not_empty'), 'value' => 'text', 'table' => 'contacts'),
        'field' => array('label' => lang('Contact field'), 'family' => 'contact', 'ops' => array('eq', 'neq', 'contains', 'empty', 'not_empty'), 'value' => 'text', 'table' => 'contacts'),

        'email_opt_in' => array('label' => lang('Accepts e-mail'), 'family' => 'consent', 'ops' => array('yes', 'no'), 'value' => 'none', 'table' => 'contacts'),
        'consent' => array('label' => lang('Consent'), 'family' => 'consent', 'ops' => array('granted', 'not_granted'), 'value' => 'consent', 'table' => 'consent_log'),

        'membership' => array('label' => lang('Membership'), 'family' => 'membership', 'ops' => array('member', 'active', 'expired', 'expiring', 'not_member'), 'value' => 'none', 'table' => 'contacts'),

        'customer' => array('label' => lang('Has bought'), 'family' => 'orders', 'ops' => array('yes', 'no'), 'value' => 'none', 'table' => 'orders', 'shop' => true),
        'order_count' => array('label' => lang('Number of orders'), 'family' => 'orders', 'ops' => array('gte', 'lte', 'eq'), 'value' => 'number', 'table' => 'orders', 'shop' => true),
        'order_total' => array('label' => lang('Total spent'), 'family' => 'orders', 'ops' => array('gte', 'lte'), 'value' => 'money', 'table' => 'orders', 'shop' => true),
        'last_order' => array('label' => lang('Last order'), 'family' => 'orders', 'ops' => array('within', 'not_within'), 'value' => 'days', 'table' => 'orders', 'shop' => true),
        'bought_product' => array('label' => lang('Bought a product'), 'family' => 'orders', 'ops' => array('yes', 'no'), 'value' => 'product', 'table' => 'order_items', 'shop' => true),
        'bought_product_group' => array('label' => lang('Bought from a product group'), 'family' => 'orders', 'ops' => array('yes', 'no'), 'value' => 'product_group', 'table' => 'products_groups_xref', 'shop' => true),
        'left_cart' => array('label' => lang('Left a cart'), 'family' => 'orders', 'ops' => array('within'), 'value' => 'days', 'table' => 'orders', 'shop' => true),
        'rhythm_stage' => array('label' => lang('Rhythm stage'), 'family' => 'orders', 'ops' => array('eq', 'neq'), 'value' => 'stage', 'table' => 'customer_rhythm', 'shop' => true),
        'returned' => array('label' => lang('Asked for a return'), 'family' => 'returns', 'ops' => array('within', 'not_within'), 'value' => 'days', 'table' => 'order_returns', 'shop' => true),

        'subscription' => array('label' => lang('Subscription'), 'family' => 'subscriptions', 'ops' => array('eq', 'neq'), 'value' => 'status', 'table' => 'subscriptions', 'shop' => true),

        'submitted_form' => array('label' => lang('Sent a form'), 'family' => 'forms', 'ops' => array('yes', 'no'), 'value' => 'form', 'table' => 'forms'),
        'form_field' => array('label' => lang('A form answer'), 'family' => 'forms', 'ops' => array('eq', 'contains'), 'value' => 'form_field', 'table' => 'form_data'),

        'booking_visited' => array('label' => lang('Last visit'), 'family' => 'bookings', 'ops' => array('within', 'not_within'), 'value' => 'days', 'service' => true, 'table' => 'bookings'),
        'booking_service' => array('label' => lang('Came for a service'), 'family' => 'bookings', 'ops' => array('yes', 'no'), 'value' => 'booking_service', 'table' => 'bookings'),
        'booking_ahead' => array('label' => lang('Has a booking ahead'), 'family' => 'bookings', 'ops' => array('yes', 'no'), 'value' => 'none', 'table' => 'bookings'),
        'booking_missed' => array('label' => lang('Did not come'), 'family' => 'bookings', 'ops' => array('within', 'not_within'), 'value' => 'days', 'table' => 'bookings'),

        'visited' => array('label' => lang('Visited the site'), 'family' => 'visits', 'ops' => array('within', 'not_within'), 'value' => 'days', 'table' => 'visitors', 'shop' => true),
        'landing_page' => array('label' => lang('Landing page'), 'family' => 'visits', 'ops' => array('eq'), 'value' => 'text', 'window' => true, 'table' => 'visitors', 'shop' => true),
        'utm_source' => array('label' => lang('UTM source'), 'family' => 'visits', 'ops' => array('eq'), 'value' => 'text', 'window' => true, 'table' => 'visitors', 'shop' => true),
        'utm_campaign' => array('label' => lang('UTM campaign'), 'family' => 'visits', 'ops' => array('eq'), 'value' => 'text', 'window' => true, 'table' => 'visitors', 'shop' => true),

        'interest_score' => array('label' => lang('Interest score'), 'family' => 'interest', 'ops' => array('gte', 'lte'), 'value' => 'number', 'table' => 'contact_scores'),
        'interest_folder' => array('label' => lang('Interested in a folder'), 'family' => 'interest', 'ops' => array('yes', 'no'), 'value' => 'folder', 'table' => 'contact_scores'),
        'interest_product_group' => array('label' => lang('Interested in a product group'), 'family' => 'interest', 'ops' => array('yes', 'no'), 'value' => 'product_group', 'table' => 'contact_scores', 'shop' => true),

        'feedback_band' => array('label' => lang('Last survey score'), 'family' => 'feedback', 'ops' => array('eq', 'neq'), 'value' => 'band', 'table' => 'feedback_responses'),
        'feedback_answered' => array('label' => lang('Answered a survey'), 'family' => 'feedback', 'ops' => array('within', 'not_within'), 'value' => 'days', 'table' => 'feedback_responses'),

        'group' => array('label' => lang('Contact group'), 'family' => 'groups', 'ops' => array('in', 'not_in'), 'value' => 'contact_group', 'table' => 'contacts_contact_groups_xref'),
    );
}

/**
 * The subscription states a "Subscription" condition may name.
 *
 * @return string[]
 */
function pg_audience_subscription_statuses()
{
    return function_exists('pg_subscription_statuses')
        ? pg_subscription_statuses()
        : array('active', 'past_due', 'paused', 'cancelled', 'ended');
}

/**
 * A rule set brought to its one shape: {match, conditions}; unknown keys,
 * operators and fields dropped, values cut to their kind and bounds, a
 * nested set kept one level deep only and dropped when it is left empty, at
 * most PG_AUDIENCE_MAX_CONDITIONS per level. Takes the decoded JSON or the
 * JSON text.
 *
 * @param mixed $rules
 * @return array
 */
function pg_audience_rules_clean($rules)
{
    if (is_string($rules)) {
        $rules = json_decode($rules, true);
    }

    return pg_audience_rules_clean_level(is_array($rules) ? $rules : array(), 0);
}

/**
 * One level of pg_audience_rules_clean().
 *
 * @param array $rules
 * @param int   $depth 0 for the top, 1 for a nested set
 * @return array
 */
function pg_audience_rules_clean_level(array $rules, $depth)
{
    $clean = array(
        'match' => (isset($rules['match']) && ($rules['match'] === 'any')) ? 'any' : 'all',
        'conditions' => array(),
    );

    $conditions = (isset($rules['conditions']) && is_array($rules['conditions'])) ? $rules['conditions'] : array();

    foreach ($conditions as $condition) {
        if (count($clean['conditions']) >= PG_AUDIENCE_MAX_CONDITIONS) {
            break;
        }

        if (!is_array($condition)) {
            continue;
        }

        if (isset($condition['conditions'])) {
            if ($depth > 0) {
                continue;
            }

            $nested = pg_audience_rules_clean_level($condition, 1);

            if ($nested['conditions']) {
                $clean['conditions'][] = $nested;
            }

            continue;
        }

        $condition = pg_audience_condition_clean($condition);

        if ($condition !== null) {
            $clean['conditions'][] = $condition;
        }
    }

    return $clean;
}

/**
 * One condition in its shape, or null when it cannot be one.
 *
 * @param array $condition
 * @return array|null
 */
function pg_audience_condition_clean(array $condition)
{
    $catalogue = pg_audience_conditions();
    $key = isset($condition['key']) && is_string($condition['key']) ? $condition['key'] : '';

    if (!isset($catalogue[$key])) {
        return null;
    }

    $entry = $catalogue[$key];
    $op = isset($condition['op']) && is_string($condition['op']) ? $condition['op'] : '';

    if (!in_array($op, $entry['ops'], true)) {
        return null;
    }

    $clean = array('key' => $key, 'op' => $op);
    $value = isset($condition['value']) ? $condition['value'] : null;

    if ($key === 'field') {
        $field = isset($condition['field']) && is_string($condition['field']) ? $condition['field'] : '';

        if (!array_key_exists($field, pg_audience_contact_fields())) {
            return null;
        }

        $clean['field'] = $field;
    }

    if ($key === 'membership') {
        if ($op !== 'expiring') {
            return $clean;
        }

        $days = pg_audience_int($value, 1, PG_AUDIENCE_MAX_DAYS);

        if ($days === null) {
            return null;
        }

        $clean['value'] = $days;

        return $clean;
    }

    switch ($entry['value']) {
        case 'none':
            return $clean;

        case 'text':
            if (($op === 'empty') || ($op === 'not_empty')) {
                return $clean;
            }

            $text = pg_audience_text($value);

            if ($text === '') {
                return null;
            }

            $clean['value'] = $text;
            break;

        case 'number':
            // An interest score is out of 100 (contact_scores.interest).
            $number = pg_audience_int($value, 0, ($key === 'interest_score') ? 100 : PG_AUDIENCE_MAX_NUMBER);

            if ($number === null) {
                return null;
            }

            $clean['value'] = $number;
            break;

        case 'money':
            // Integer minor units, as orders.total.
            $number = pg_audience_int($value, 0, PG_AUDIENCE_MAX_NUMBER);

            if ($number === null) {
                return null;
            }

            $clean['value'] = $number;
            break;

        case 'days':
            $days = pg_audience_int($value, 1, PG_AUDIENCE_MAX_DAYS);

            if ($days === null) {
                return null;
            }

            $clean['value'] = $days;
            break;

        case 'product':
        case 'product_group':
        case 'folder':
        case 'contact_group':
        case 'form':
        case 'booking_service':
            $id = pg_audience_int($value, 1, 4294967295);

            if ($id === null) {
                return null;
            }

            $clean['value'] = $id;
            break;

        case 'form_field':
            $field_id = pg_audience_int(isset($condition['field']) ? $condition['field'] : null, 1, 4294967295);
            $text = pg_audience_text($value);

            if (($field_id === null) || ($text === '')) {
                return null;
            }

            $clean['field'] = $field_id;
            $clean['value'] = $text;
            break;

        case 'consent':
            if (!is_string($value) || !array_key_exists($value, pg_audience_consents())) {
                return null;
            }

            $clean['value'] = $value;
            break;

        case 'status':
            if (!is_string($value) || !in_array($value, pg_audience_subscription_statuses(), true)) {
                return null;
            }

            $clean['value'] = $value;
            break;

        case 'stage':
            // A stage name of customer rhythm, kept as its name.
            if (!is_string($value) || (pg_customer_rhythm_stage_pick($value) === '')) {
                return null;
            }

            $clean['value'] = $value;
            break;

        case 'band':
            // A survey score's band, kept as its word: low, middle, high.
            if (!is_string($value) || !in_array($value, array('low', 'middle', 'high'), true)) {
                return null;
            }

            $clean['value'] = $value;
            break;

        default:
            return null;
    }

    if (!empty($entry['window'])) {
        $days = pg_audience_int(isset($condition['days']) ? $condition['days'] : null, 1, PG_AUDIENCE_MAX_DAYS);

        if ($days === null) {
            return null;
        }

        $clean['days'] = $days;
    }

    if (!empty($entry['service']) && isset($condition['service']) && ($condition['service'] !== '')) {
        $service = pg_audience_int($condition['service'], 1, 4294967295);

        // One that cannot be read never becomes "any service".
        if ($service === null) {
            return null;
        }

        $clean['service'] = $service;
    }

    return $clean;
}

/**
 * A whole number within bounds, or null (a numeric string counts; a
 * fraction, a negative below the floor or anything else does not).
 *
 * @param mixed $value
 * @param int   $min
 * @param int   $max
 * @return int|null
 */
function pg_audience_int($value, $min, $max)
{
    if (is_int($value)) {
        $number = $value;
    } elseif (is_string($value) && (preg_match('/^\s*[0-9]{1,10}\s*$/', $value) === 1)) {
        $number = (int) trim($value);
    } elseif (is_float($value) && is_finite($value) && (floor($value) === $value) && (abs($value) < 1e10)) {
        $number = (int) $value;
    } else {
        return null;
    }

    if (($number < $min) || ($number > $max)) {
        return null;
    }

    return $number;
}

/**
 * A text value trimmed and cut to PG_AUDIENCE_MAX_TEXT characters, '' when
 * it is not text.
 *
 * @param mixed $value
 * @return string
 */
function pg_audience_text($value)
{
    if (!is_string($value) && !is_int($value)) {
        return '';
    }

    // preg_replace() with /u gives null for bytes that are not UTF-8: that is
    // no text, so it becomes '' rather than null reaching trim().
    $text = trim((string) preg_replace('/[\x00-\x1F\x7F]+/u', ' ', (string) $value));

    if (function_exists('mb_substr')) {
        return mb_substr($text, 0, PG_AUDIENCE_MAX_TEXT, 'UTF-8');
    }

    return substr($text, 0, PG_AUDIENCE_MAX_TEXT);
}

/**
 * The SELECT of the ids of the contacts a rule set selects, with its values
 * as ? placeholders: array('sql' => ..., 'params' => array(...)), for
 * db_q($sql, $params). Only a rule about bookings runs a query here, for the
 * bookings taken by phone (pg_audience_booked_by_phone()). A rule set with no
 * condition selects nobody.
 *
 * @param mixed    $rules a rule set (cleaned here)
 * @param int|null $now   the time the day windows count back from
 * @return array
 */
function pg_audience_sql($rules, $now = null)
{
    $rules = pg_audience_rules_clean($rules);
    $now = ($now === null) ? time() : (int) $now;
    $params = array();

    $where = pg_audience_sql_level($rules, $now, $params);

    if ($where === '') {
        return array('sql' => 'SELECT contacts.id FROM contacts WHERE 1 = 0', 'params' => array());
    }

    return array('sql' => 'SELECT contacts.id FROM contacts WHERE ' . $where, 'params' => $params);
}

/**
 * The predicate of one level, '' when it has no condition.
 *
 * @param array $rules  a cleaned level
 * @param int   $now
 * @param array $params the placeholders' values, added to in order
 * @return string
 */
function pg_audience_sql_level(array $rules, $now, array &$params)
{
    $parts = array();

    foreach ($rules['conditions'] as $condition) {
        if (isset($condition['conditions'])) {
            $part = pg_audience_sql_level($condition, $now, $params);
        } else {
            $part = pg_audience_sql_condition($condition, $now, $params);
        }

        if ($part !== '') {
            $parts[] = $part;
        }
    }

    if (!$parts) {
        return '';
    }

    return '(' . implode(($rules['match'] === 'any') ? ' OR ' : ' AND ', $parts) . ')';
}

/**
 * Leaves out the orders whose money went back whole, the part gift cards or
 * store credit paid included (pg_order_refund_state_sql()): a coupon for
 * every fifth order counts what the customer kept. A part refund still counts.
 * For finished orders: a paid one without a refund is kept before the cards'
 * rows are looked at, which every order would be read for.
 *
 * @param array|null $known as pg_order_refund_state_sql() takes it, read when null
 * @return string ' AND (…)', '' on a site whose update has not run yet
 */
function pg_audience_order_kept_sql($known = null)
{
    if (($known === null) && !pg_schema_has('orders', 'refunded_amount')) {
        return '';
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_refund_state.php');

    $known = is_array($known) ? $known : pg_order_refund_state_known();

    return ' AND ((orders.total > 0 AND COALESCE(orders.refunded_amount, 0) <= 0'
        . (!empty($known['refund_status']) ? " AND orders.refund_status <> 'refunded'" : '')
        . ') OR ' . pg_order_refund_state_sql($known) . " <> 'refunded')";
}

/**
 * The predicate of one cleaned condition on contacts.id.
 *
 * @param array $c
 * @param int   $now
 * @param array $params
 * @return string
 */
function pg_audience_sql_condition(array $c, $now, array &$params)
{
    $op = $c['op'];
    $value = isset($c['value']) ? $c['value'] : null;
    $since = isset($c['value']) && is_int($c['value']) ? $now - ($c['value'] * 86400) : 0;
    // A finished order: a cart is no purchase and a cancelled order is none
    // either, as customer value and customer rhythm read them.
    $complete = "orders.status IN ('complete', 'exported') AND orders.contact_id <> 0" . pg_contact_since_sql('orders', null);
    // An order that follows another is no purchase more, and one given back
    // whole is none at all: how many and how lately leave both out, the
    // products do not; the amount spent takes the money back off itself.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_follow_counts.php');
    $sales = $complete . pg_order_own_sale_sql() . pg_audience_order_kept_sql();

    switch ($c['key']) {
        case 'country':
        case 'city':
            $column = $c['key'];
            $params[] = $value;
            $params[] = $value;
            $match = "(COALESCE(contacts.business_" . $column . ", '') = ? OR COALESCE(contacts.home_" . $column . ", '') = ?)";

            return ($op === 'eq') ? $match : '(NOT ' . $match . ')';

        case 'lead_source':
        case 'field':
            $column = 'contacts.' . (($c['key'] === 'field') ? $c['field'] : 'lead_source');

            return pg_audience_sql_text("COALESCE(" . $column . ", '')", $op, $value, $params);

        case 'email_opt_in':
            $match = "(contacts.opt_in = 1 AND COALESCE(contacts.email_address, '') <> '')";

            return ($op === 'yes') ? $match : '(NOT ' . $match . ')';

        case 'consent':
            list($channel, $purpose) = explode(':', $value, 2);
            $params[] = $channel;
            $params[] = $purpose;
            // The latest answered row of the channel and purpose decides, by
            // time and then id, as pg_consent_log_current() reads it; a
            // pending row is no answer.
            $sub = "SELECT consent_log.contact_id FROM consent_log"
                . " WHERE consent_log.contact_id <> 0 AND consent_log.channel = ? AND consent_log.purpose = ?"
                . " AND consent_log.status = 'granted'" . pg_contact_since_sql('consent_log', null)
                . " AND NOT EXISTS (SELECT 1 FROM consent_log AS later"
                . " WHERE later.contact_id = consent_log.contact_id AND later.channel = consent_log.channel"
                . " AND later.purpose = consent_log.purpose AND later.status <> 'pending'"
                . " AND (later.created_at > consent_log.created_at"
                . " OR (later.created_at = consent_log.created_at AND later.id > consent_log.id)))";

            return pg_audience_sql_in($sub, $op === 'granted');

        case 'membership':
            $member = "COALESCE(contacts.member_id, '') <> ''";
            // expiration_date is a day in the site's zone, which init.php
            // gives PHP: UTC's day is another one for hours each day.
            $today = date('Y-m-d', $now);

            if ($op === 'member') {
                return '(' . $member . ')';
            }

            if ($op === 'not_member') {
                return '(NOT (' . $member . '))';
            }

            if ($op === 'active') {
                $params[] = $today;

                return "(" . $member . " AND (contacts.expiration_date >= ? OR contacts.expiration_date = '0000-00-00'))";
            }

            if ($op === 'expired') {
                $params[] = $today;

                return "(" . $member . " AND contacts.expiration_date < ? AND contacts.expiration_date <> '0000-00-00')";
            }

            $params[] = $today;
            // Calendar days: n times 86400 seconds from midnight ends a day
            // short after the 25-hour day of a clock change.
            $params[] = date('Y-m-d', strtotime($today . ' +' . (int) $value . ' days'));

            return "(" . $member . " AND contacts.expiration_date >= ? AND contacts.expiration_date <= ?)";

        case 'customer':
            return pg_audience_sql_did("SELECT orders.contact_id FROM orders WHERE " . $sales, $op === 'yes', array(), $params);

        case 'order_count':
        case 'order_total':
            // The amount spent counts an order kept in another currency in
            // base units at its rate (includes/fn/order_currency.php), less
            // what was refunded, as the Customers Report counts it.
            $measure = ($c['key'] === 'order_count') ? 'COUNT(*)' : 'SUM(' . pg_order_base_sql(pg_customer_value_order_amount_sql('orders', pg_schema_has('orders', 'refunded_amount'))) . ')';
            $grouped = "SELECT orders.contact_id FROM orders WHERE " . (($c['key'] === 'order_count') ? $sales : $complete) . " GROUP BY orders.contact_id HAVING " . $measure;

            if ($op === 'gte') {
                if ($value === 0) {
                    return '(1 = 1)';
                }

                $params[] = $value;

                return pg_audience_sql_in($grouped . ' >= ?', true);
            }

            if (($op === 'eq') && ($value > 0)) {
                $params[] = $value;

                return pg_audience_sql_in($grouped . ' = ?', true);
            }

            // At most n (or exactly none): every contact but those above n,
            // so a contact with no order counts as 0.
            $params[] = $value;

            return pg_audience_sql_in($grouped . ' > ?', false);

        case 'last_order':
            return pg_audience_sql_did("SELECT orders.contact_id FROM orders WHERE " . $sales . " AND orders.order_date >= ?", $op === 'within', array($since), $params);

        case 'bought_product':
        case 'bought_product_group':
            // On a line of its own, or inside a bundle: a bundle's line names
            // the bundle, what it was sold with is in order_item_components.
            // Two sub-queries rather than a UNION, which MySQL would run
            // again for every contact.
            $bought = array();

            foreach (array('order_items', 'order_item_components') as $table) {
                $bought[] = pg_audience_sql_did("SELECT orders.contact_id FROM orders"
                    . " INNER JOIN " . $table . " ON " . $table . ".order_id = orders.id"
                    . (($c['key'] === 'bought_product')
                        ? " WHERE " . $complete . " AND " . $table . ".product_id = ?"
                        : " INNER JOIN products_groups_xref ON products_groups_xref.product = " . $table . ".product_id"
                            . " WHERE " . $complete . " AND products_groups_xref.product_group = ?"), $op === 'yes', array($value), $params);
            }

            return '(' . implode(($op === 'yes') ? ' OR ' : ' AND ', $bought) . ')';

        case 'left_cart':
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/counter_sale.php');
            $params[] = $since;

            // A cart left open on the till carries the cashier's own contact.
            return pg_audience_sql_in("SELECT orders.contact_id FROM orders"
                . " INNER JOIN order_items ON order_items.order_id = orders.id"
                . " WHERE orders.status = 'incomplete' AND orders.contact_id <> 0 AND orders.last_modified_timestamp >= ?"
                . " AND " . pg_cart_started_sql()
                . pg_counter_sale_left_out_sql('orders') . pg_contact_since_sql('orders', null), true);

        case 'returned':
            $params[] = $since;

            return pg_audience_sql_in("SELECT orders.contact_id FROM order_returns"
                . " INNER JOIN orders ON orders.id = order_returns.order_id"
                . " WHERE orders.contact_id <> 0 AND order_returns.requested_at >= ?" . pg_contact_since_sql('orders', null), $op === 'within');

        case 'subscription':
            $params[] = $value;

            return pg_audience_sql_in("SELECT user.user_contact FROM subscriptions"
                . " INNER JOIN user ON user.user_id = subscriptions.user_id"
                . " WHERE user.user_contact IS NOT NULL AND subscriptions.status = ?", $op === 'eq');

        case 'rhythm_stage':
            // Any customer_rhythm row naming the contact in that stage: a
            // contact whose orders went under two keys can hold two rows.
            $params[] = pg_customer_rhythm_stage_code($value);

            return pg_audience_sql_in("SELECT customer_rhythm.contact_id FROM customer_rhythm"
                . " WHERE customer_rhythm.contact_id <> 0 AND customer_rhythm.stage = ?", $op === 'eq');

        case 'feedback_band':
            // The band of the contact's latest answer; "is not" also takes
            // a contact who never answered, as "Rhythm stage" does.
            $params[] = array('low' => PG_FEEDBACK_BAND_LOW, 'middle' => PG_FEEDBACK_BAND_MIDDLE, 'high' => PG_FEEDBACK_BAND_HIGH)[$value];

            return pg_audience_sql_in("SELECT feedback_responses.contact_id FROM feedback_responses"
                . " WHERE feedback_responses.contact_id <> 0 AND feedback_responses.answered_at <> 0 AND feedback_responses.band = ?" . pg_contact_since_sql('feedback_responses', null)
                . " AND feedback_responses.answered_at = (SELECT MAX(later.answered_at) FROM feedback_responses AS later"
                . " WHERE later.contact_id = feedback_responses.contact_id)", $op === 'eq');

        case 'feedback_answered':
            $params[] = $since;

            return pg_audience_sql_in("SELECT feedback_responses.contact_id FROM feedback_responses"
                . " WHERE feedback_responses.contact_id <> 0 AND feedback_responses.answered_at >= ?" . pg_contact_since_sql('feedback_responses', null), $op === 'within');

        case 'submitted_form':
            return pg_audience_sql_did("SELECT forms.contact_id FROM forms"
                . " WHERE forms.contact_id <> 0 AND forms.complete = 1 AND forms.page_id = ?" . pg_contact_since_sql('forms', null) . pg_audience_attendees_sql(array($value)), $op === 'yes', array($value), $params);

        case 'form_field':
            $params[] = $c['field'];
            $sub = "SELECT forms.contact_id FROM form_data"
                . " INNER JOIN forms ON forms.id = form_data.form_id"
                . " WHERE forms.contact_id <> 0 AND forms.complete = 1 AND form_data.form_field_id = ?" . pg_contact_since_sql('forms', null) . pg_audience_attendees_sql() . " AND ";

            if ($op === 'eq') {
                $params[] = $value;

                return pg_audience_sql_in($sub . 'form_data.data = ?', true);
            }

            $params[] = pg_list_like_pattern($value);

            return pg_audience_sql_in($sub . 'form_data.data LIKE ?', true);

        // A visit is a booking somebody came to: confirmed or done, and over.
        // The days count from its end.
        case 'booking_visited':
            $service = isset($c['service']) ? $c['service'] : 0;

            return pg_audience_sql_booked("bookings.status IN ('confirmed', 'done') AND bookings.end_at <= ? AND bookings.end_at >= ?"
                . (($service > 0) ? ' AND bookings.service_id = ?' : ''), $op === 'within', array_merge(array($now, $since), ($service > 0) ? array($service) : array()), $params);

        case 'booking_service':
            return pg_audience_sql_booked("bookings.status IN ('confirmed', 'done') AND bookings.end_at <= ? AND bookings.service_id = ?", $op === 'yes', array($now, $value), $params);

        case 'booking_ahead':
            // One under way is still ahead, also when the staff marked it
            // done before its end: a contact leaving the chair is not taken
            // for one who has nothing booked.
            return pg_audience_sql_booked("bookings.status IN ('requested', 'confirmed', 'done') AND bookings.end_at > ?", $op === 'yes', array($now), $params);

        case 'booking_missed':
            return pg_audience_sql_booked("bookings.status = 'no_show' AND bookings.end_at >= ?", $op === 'within', array($since), $params);

        case 'visited':
            $params[] = $since;

            return pg_audience_sql_in(pg_audience_sql_visits(''), $op === 'within');

        case 'landing_page':
        case 'utm_source':
        case 'utm_campaign':
            $column = ($c['key'] === 'landing_page') ? 'landing_page_name' : $c['key'];
            $params[] = $now - ($c['days'] * 86400);
            $params[] = $value;

            return pg_audience_sql_in(pg_audience_sql_visits(' AND visitors.' . $column . ' = ?'), true);

        case 'interest_score':
            // "At most" also takes a contact never scored (no visit tied to
            // them), as "Number of orders" takes one who never ordered.
            $params[] = $value;

            return ($op === 'gte')
                ? pg_audience_sql_in('SELECT contact_scores.contact_id FROM contact_scores WHERE contact_scores.interest >= ?', true)
                : pg_audience_sql_in('SELECT contact_scores.contact_id FROM contact_scores WHERE contact_scores.interest > ?', false);

        case 'interest_folder':
        case 'interest_product_group':
            $params[] = pg_audience_topic_pattern(($c['key'] === 'interest_folder') ? 'folder' : 'category', $value);

            return pg_audience_sql_in('SELECT contact_scores.contact_id FROM contact_scores WHERE contact_scores.topics LIKE ?', $op === 'yes');

        case 'group':
            $params[] = $value;
            $members = pg_audience_sql_in("SELECT contacts_contact_groups_xref.contact_id FROM contacts_contact_groups_xref"
                . " WHERE contacts_contact_groups_xref.contact_group_id = ?", $op === 'in');

            if ($op === 'in') {
                return $members;
            }

            // A deleted group keeps its id in the rules that named it and has
            // no rows left: "is not in" it would select every contact. It
            // selects nobody, as "is in" it does.
            $params[] = $value;

            return '(' . $members . ' AND EXISTS (SELECT 1 FROM contact_groups WHERE contact_groups.id = ?))';
    }

    return '';
}

/**
 * The LIKE pattern finding one interest among a contact_scores.topics JSON
 * list: the start of its object as json_encode() writes the rows of
 * pg_lead_interest_topics() (id, then kind, both plain ASCII), so neither a
 * name's escaping nor another kind's id can match. Pure.
 *
 * @param string $kind 'folder' or 'category'
 * @param int    $id   the folder's or the product group's id
 * @return string
 */
function pg_audience_topic_pattern($kind, $id)
{
    return '%{"id":' . (int) $id . ',"kind":"' . (($kind === 'category') ? 'category' : 'folder') . '",%';
}

/**
 * The contacts whose orders came from a visit since a time (the first
 * placeholder), with an extra test on the visit.
 *
 * @param string $extra ' AND ...' or ''
 * @return string
 */
function pg_audience_sql_visits($extra)
{
    return "SELECT orders.contact_id FROM visitors"
        . " INNER JOIN orders ON orders.id = visitors.order_id"
        . " WHERE visitors.start_timestamp >= ? AND visitors.order_id <> 0 AND orders.contact_id <> 0" . pg_contact_since_sql('orders', null) . $extra;
}

/**
 * contacts.id IN / NOT IN a sub-query.
 *
 * @param string $sub
 * @param bool   $in
 * @return string
 */
function pg_audience_sql_in($sub, $in)
{
    return '(contacts.id ' . ($in ? 'IN' : 'NOT IN') . ' (' . $sub . '))';
}

/**
 * The condition that leaves the records of cancelled orders and of tickets
 * given back (includes/fn/order_made_state.php) out of the form rules: who
 * gave the ticket back is no attendee to write to.
 *
 * @param array $page_ids the forms' pages, empty for every form
 * @return string starting with AND, or ''
 */
function pg_audience_attendees_sql(array $page_ids = array())
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_made_state.php');

    return pg_order_made_attendees_sql($page_ids);
}

/**
 * The contacts who did something, or did not. A visitor who is not signed in
 * gets a new contact with every form and order, so an imported contact has no
 * row of what the same person did on the site. "Did not" therefore leaves out
 * every contact with the e-mail address of one who did, as an excluded group
 * of a campaign does; a contact without an address is judged alone.
 *
 * @param string $sub    the contact ids of those who did it
 * @param bool   $did
 * @param array  $values the values of $sub's placeholders
 * @param array  $params
 * @return string
 */
function pg_audience_sql_did($sub, $did, array $values, array &$params)
{
    $params = array_merge($params, $values);

    if ($did) {
        return pg_audience_sql_in($sub, true);
    }

    $params = array_merge($params, $values);

    // Not a NOT EXISTS: that would read $sub again for every contact.
    return '(' . pg_audience_sql_in($sub, false)
        . " AND COALESCE(" . pg_email_address_exact_sql('contacts.email_address') . ", '') NOT IN (SELECT " . pg_email_address_exact_sql('same.email_address') . " FROM contacts AS same"
        . " WHERE same.email_address <> '' AND same.id IN (" . $sub . ')))';
}

/**
 * The contacts with a booking of a kind, or without one. A booking holds no
 * contact: it is of the contacts with its e-mail address, and of the contact
 * of the account it was made with when no contact has that address, as Edit
 * Booking's customer card is found; one whose address went in a merge is of
 * the contact that stayed (pg_contact_booking_merged_of()). One without an address and an account is
 * of the contact with its phone number and name (pg_audience_booked_by_phone()).
 * "Without" leaves out every contact of the address (pg_audience_sql_did()).
 * Both select nobody on a site with no booking and no service switched on.
 *
 * @param string $where  a test on bookings, with ? placeholders
 * @param bool   $did
 * @param array  $values the values of $where's placeholders
 * @param array  $params
 * @return string
 */
function pg_audience_sql_booked($where, $did, array $values, array &$params)
{
    $on = pg_audience_bookings_on_sql();
    $params = array_merge($params, $values);
    // A contact without an address is not looked up: the database would read
    // every booking without one for it, all those taken by phone.
    $by_address = ($did ? "(contacts.email_address <> '' AND " : "(COALESCE(contacts.email_address, '') = '' OR NOT ")
        . "EXISTS (SELECT 1 FROM bookings WHERE bookings.email <> '' AND "
        . pg_email_address_outer_sql('bookings.email', 'contacts.email_address', 'contacts.id') . ' AND ' . $where . '))';
    $phone_ids = pg_audience_booked_by_phone($where, $values);
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/contact_booking_addresses.php');
    $merged_ids = pg_contact_booking_merged_of($where, $values);
    $by_account = pg_audience_sql_did("SELECT user.user_contact FROM bookings"
        . " INNER JOIN user ON user.user_id = bookings.user_id"
        . " LEFT JOIN contacts AS named ON " . pg_email_address_columns_sql('named.email_address', 'bookings.email') . " AND named.email_address <> ''"
        . " WHERE bookings.user_id <> 0 AND user.user_contact IS NOT NULL AND named.id IS NULL" . ($merged_ids ? " AND bookings.id NOT IN (" . implode(', ', array_keys($merged_ids)) . ")" : '') . " AND " . $where, $did, $values, $params);

    $parts = array($by_address, $by_account);

    $phone_ids = array_unique(array_merge($phone_ids, $merged_ids));

    if ($phone_ids) {
        $parts[] = pg_audience_sql_did(implode(', ', $phone_ids), $did, array(), $params);
    }

    return '(' . $on . ' AND (' . implode($did ? ' OR ' : ' AND ', $parts) . '))';
}

/**
 * The contacts with a booking of a kind that was taken by phone: without an
 * e-mail address and without an account. Whose each is, Edit Contact's
 * Bookings card answers (pg_contact_bookings_contact_ids()): the number and
 * the whole name, never one of them alone.
 *
 * @param string $where  a test on bookings, with ? placeholders
 * @param array  $values their values
 * @return int[] contact ids, ascending
 */
function pg_audience_booked_by_phone($where, array $values)
{
    static $answers = array();

    if (!pg_booking_ready()) {
        return array();
    }

    $query = pg_db_bind("SELECT bookings.id, bookings.name, bookings.email, bookings.phone, bookings.user_id FROM bookings"
        . " WHERE bookings.email = '' AND bookings.phone <> '' AND bookings.user_id = 0 AND " . $where, $values, 'escape');

    // A pass over the contacts asks the same for each of its pages.
    if (!isset($answers[$query])) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/contact_bookings.php');

        $ids = array_keys(pg_audience_id_set(pg_contact_bookings_contact_ids((array) db_items($query))));
        sort($ids);
        $answers = array_slice($answers, -39, null, true) + array($query => $ids);
    }

    return $answers[$query];
}

/**
 * The SQL test that a rule about bookings counts: a bookable service is
 * switched on or there is a booking, of any status. Services switched off for
 * a holiday must not empty a group: its flows would read that as people
 * leaving. Both sub-queries stop at their first row.
 *
 * @return string
 */
function pg_audience_bookings_on_sql()
{
    return '(EXISTS (SELECT 1 FROM booking_services WHERE booking_services.enabled = 1) OR EXISTS (SELECT 1 FROM bookings))';
}

/**
 * Whether a rule about bookings counts on this site
 * (pg_audience_bookings_on_sql()).
 *
 * @param bool|null $on null reads the site, a given answer is kept
 * @return bool
 */
function pg_audience_bookings_on($on = null)
{
    if ($on !== null) {
        return (bool) $on;
    }

    return pg_booking_ready() && ((int) db_value('SELECT ' . pg_audience_bookings_on_sql()) === 1);
}

/**
 * Whether a rule set has a condition about bookings on a site with no
 * booking and no service switched on: it matches no contact, and the group's card says so.
 *
 * @param mixed     $rules
 * @param bool|null $bookings_on null reads the site
 * @return bool
 */
function pg_audience_bookings_idle($rules, $bookings_on = null)
{
    return (bool) pg_audience_marked_conditions($rules, 'bookings') && !pg_audience_bookings_on($bookings_on);
}

/**
 * A text test on a column expression.
 *
 * @param string $column
 * @param string $op
 * @param mixed  $value
 * @param array  $params
 * @return string
 */
function pg_audience_sql_text($column, $op, $value, array &$params)
{
    switch ($op) {
        case 'empty':
            return '(' . $column . " = '')";

        case 'not_empty':
            return '(' . $column . " <> '')";

        case 'contains':
            $params[] = pg_list_like_pattern($value);

            return '(' . $column . ' LIKE ?)';

        case 'neq':
            $params[] = $value;

            return '(' . $column . ' <> ?)';
    }

    $params[] = $value;

    return '(' . $column . ' = ?)';
}

/**
 * How many contacts a rule set selects now, null when it cannot be counted
 * (before the upgrade, or a failed query).
 *
 * @param mixed $rules
 * @return int|null
 */
function pg_audience_count($rules)
{
    if (!pg_audience_ready()) {
        return null;
    }

    $query = pg_audience_sql($rules);
    $result = db_q('SELECT COUNT(*) FROM (' . $query['sql'] . ') AS audience', $query['params']);

    if (!$result) {
        return null;
    }

    $row = mysqli_fetch_row($result);

    return $row ? (int) $row[0] : 0;
}

// The recompute (AU2): at most once an hour a group, at most this many
// seconds of a general job tick, pages of this many contact ids.
define('PG_AUDIENCE_INTERVAL', 3600);
define('PG_AUDIENCE_TICK_SECONDS', 20);
define('PG_AUDIENCE_PAGE', 10000);
define('PG_AUDIENCE_WRITE_CHUNK', 500);

/**
 * What a page of a recompute changes: the contacts the rule selects that
 * are not members yet are added; the rule-made rows whose contact the rule
 * no longer selects are removed. A contact that is a member by another
 * source (a hand, form or product row) is never added a second time, and
 * its row is never touched. Pure; each list sorted, without repeats.
 *
 * @param int[] $selected the contacts the rule selects
 * @param int[] $by_rule  the contacts with a rule-made row
 * @param int[] $by_other the contacts with a row of another source
 * @return array array('add' => int[], 'remove' => int[])
 */
function pg_audience_diff(array $selected, array $by_rule, array $by_other)
{
    $selected = pg_audience_id_set($selected);
    $by_rule = pg_audience_id_set($by_rule);
    $by_other = pg_audience_id_set($by_other);

    $add = array_keys(array_diff_key($selected, $by_rule, $by_other));
    $remove = array_keys(array_diff_key($by_rule, $selected));

    sort($add);
    sort($remove);

    return array('add' => $add, 'remove' => $remove);
}

/**
 * Positive ids as the keys of a set.
 *
 * @param array $ids
 * @return array id => true
 */
function pg_audience_id_set(array $ids)
{
    $set = array();

    foreach ($ids as $id) {
        $id = (int) $id;

        if ($id > 0) {
            $set[$id] = true;
        }
    }

    return $set;
}

/**
 * The SELECT of a rule set narrowed to one page of contact ids: after
 * $after, up to and with $upto. Pure.
 *
 * @param mixed    $rules
 * @param int      $after
 * @param int      $upto
 * @param int|null $now
 * @return array array('sql', 'params')
 */
function pg_audience_sql_page($rules, $after, $upto, $now = null)
{
    $query = pg_audience_sql($rules, $now);
    $query['sql'] .= ' AND contacts.id > ? AND contacts.id <= ?';
    $query['params'][] = (int) $after;
    $query['params'][] = (int) $upto;

    return $query;
}

/**
 * The pass's state between ticks: the ids added and removed so far, kept
 * until the whole pass is announced once.
 *
 * @param int $group_id
 * @return string
 */
function pg_audience_state_path($group_id)
{
    return PG_FUNCTIONS_DIR . '/data/temp/audience_' . (int) $group_id . '.json';
}

/**
 * @param int $group_id
 * @return array array('added' => int[], 'removed' => int[])
 */
function pg_audience_state_read($group_id)
{
    $state = array('added' => array(), 'removed' => array());
    $path = pg_audience_state_path($group_id);
    $data = is_file($path) ? json_decode((string) @file_get_contents($path), true) : null;

    foreach (array('added', 'removed') as $key) {
        if (is_array($data) && isset($data[$key]) && is_array($data[$key])) {
            $state[$key] = array_keys(pg_audience_id_set($data[$key]));
        }
    }

    return $state;
}

/**
 * @param int        $group_id
 * @param array|null $state null removes the file
 * @return void
 */
function pg_audience_state_write($group_id, $state)
{
    $path = pg_audience_state_path($group_id);

    if ($state === null) {
        if (is_file($path)) {
            @unlink($path);
        }

        return;
    }

    @file_put_contents($path, json_encode($state), LOCK_EX);
}

/**
 * Start a group's next pass from the first contact: the cursor back to 0
 * and the state file of a pass under way removed. A pass that stopped at its
 * budget goes on from its cursor with the ids it changed so far, so after a
 * change of rules it would leave the contacts below the cursor as the old
 * rules made them and announce the old pass's changes with the new ones.
 *
 * @param int $group_id
 * @return bool false on a failed query
 */
function pg_audience_pass_restart($group_id)
{
    $group_id = (int) $group_id;

    if ($group_id <= 0) {
        return false;
    }

    $result = db_q("UPDATE contact_groups SET compute_cursor = 0 WHERE id = ?", array($group_id));
    pg_audience_state_write($group_id, null);

    return (bool) $result;
}

/**
 * The ids of one SELECT of a single id column, or null on a failed query.
 *
 * @param string $sql
 * @param array  $params
 * @return int[]|null
 */
function pg_audience_ids($sql, array $params)
{
    $result = db_q($sql, $params);

    if (!$result) {
        return null;
    }

    $ids = array();

    while ($row = mysqli_fetch_row($result)) {
        $ids[] = (int) $row[0];
    }

    return $ids;
}

/**
 * Where the page after $after ends: the PG_AUDIENCE_PAGE-th contact id
 * after it, or the top of the id range when fewer are left (so rule-made
 * rows of contacts that are gone are removed on the last page). Null on a
 * failed query.
 *
 * @param int $after
 * @return array|null array('upto' => int, 'last' => bool)
 */
function pg_audience_page_end($after)
{
    $result = db_q('SELECT id FROM contacts WHERE id > ? ORDER BY id LIMIT 1 OFFSET ' . (PG_AUDIENCE_PAGE - 1), array((int) $after));

    if (!$result) {
        return null;
    }

    $row = mysqli_fetch_row($result);

    if ($row) {
        return array('upto' => (int) $row[0], 'last' => false);
    }

    return array('upto' => 4294967295, 'last' => true);
}

/**
 * The statements that write one page's change into the xref, in chunks of
 * PG_AUDIENCE_WRITE_CHUNK: inserts as 'rule' rows, deletes of 'rule' rows
 * only. Pure.
 *
 * @param int   $group_id
 * @param array $diff pg_audience_diff()
 * @return array list of array('sql', 'params')
 */
function pg_audience_write_queries($group_id, array $diff)
{
    $queries = array();

    foreach (array_chunk($diff['add'], PG_AUDIENCE_WRITE_CHUNK) as $chunk) {
        $params = array();

        foreach ($chunk as $id) {
            $params[] = (int) $id;
            $params[] = (int) $group_id;
        }

        $queries[] = array(
            'sql' => 'INSERT INTO contacts_contact_groups_xref (contact_id, contact_group_id, source) VALUES '
                . implode(', ', array_fill(0, count($chunk), "(?, ?, 'rule')")),
            'params' => $params,
        );
    }

    foreach (array_chunk($diff['remove'], PG_AUDIENCE_WRITE_CHUNK) as $chunk) {
        $queries[] = array(
            'sql' => "DELETE FROM contacts_contact_groups_xref WHERE contact_group_id = ? AND source = 'rule' AND contact_id IN ("
                . implode(', ', array_fill(0, count($chunk), '?')) . ')',
            'params' => array_merge(array((int) $group_id), array_map('intval', $chunk)),
        );
    }

    return $queries;
}

/**
 * The review shown when a group is switched to dynamic: the recompute never
 * touches its hand, form and product rows, so the user chooses at the
 * switch whether to keep them (the default), remove them, or turn them into
 * rule rows that the next recompute drops when the rule does not select
 * the contact. Pure: the count query, the counts by source from its rows,
 * and the statements of the two actions.
 *
 * @param int   $group_id
 * @param array $rows the count query's rows (array('source', 'n'))
 * @return array array('count' => query, 'counts' => array('hand', 'form',
 *               'product' => int), 'total' => int, 'remove' => query[],
 *               'to_rule' => query[]); each query array('sql', 'params')
 */
function pg_audience_switch_review($group_id, array $rows = array())
{
    $params = array((int) $group_id);
    $counts = array('hand' => 0, 'form' => 0, 'product' => 0);

    foreach ($rows as $row) {
        $source = isset($row['source']) ? (string) $row['source'] : '';

        if (isset($counts[$source])) {
            $counts[$source] += max(0, (int) (isset($row['n']) ? $row['n'] : 0));
        }
    }

    return array(
        'count' => array(
            'sql' => "SELECT source, COUNT(*) AS n FROM contacts_contact_groups_xref WHERE contact_group_id = ? AND source <> 'rule' GROUP BY source",
            'params' => $params,
        ),
        'counts' => $counts,
        'total' => array_sum($counts),
        'remove' => array(
            array('sql' => "DELETE FROM contacts_contact_groups_xref WHERE contact_group_id = ? AND source <> 'rule'", 'params' => $params),
        ),
        // The xref has no unique key: a contact that already has a rule row
        // loses its other row first, so the update leaves one row each.
        'to_rule' => array(
            array(
                'sql' => 'DELETE other FROM contacts_contact_groups_xref AS other'
                    . ' INNER JOIN contacts_contact_groups_xref AS by_rule'
                    . " ON by_rule.contact_group_id = other.contact_group_id AND by_rule.contact_id = other.contact_id AND by_rule.source = 'rule'"
                    . " WHERE other.contact_group_id = ? AND other.source <> 'rule'",
                'params' => $params,
            ),
            array('sql' => "UPDATE contacts_contact_groups_xref SET source = 'rule' WHERE contact_group_id = ? AND source <> 'rule'", 'params' => $params),
        ),
    );
}

/**
 * The choice posted with a switch to rules for the group's hand, form and
 * product rows: 'remove', 'to_rule' (keys of pg_audience_switch_review()),
 * else 'keep', which touches nothing. Pure.
 *
 * @param array $post
 * @return string
 */
function pg_audience_switch_action(array $post)
{
    $value = isset($post['switch_rows']) ? $post['switch_rows'] : '';

    return (is_string($value) && in_array($value, array('remove', 'to_rule'), true)) ? $value : 'keep';
}

/**
 * The count line of the switch review, sources with no rows left out:
 * "1,240 by hand, 30 from forms, 12 from products"; '' with no rows.
 *
 * @param array $counts pg_audience_switch_review() counts
 * @return string
 */
function pg_audience_switch_review_text(array $counts)
{
    $texts = array(
        'hand' => '{var:1} by hand',
        'form' => '{var:1} from forms',
        'product' => '{var:1} from products',
    );
    $parts = array();

    foreach ($texts as $source => $text) {
        $count = isset($counts[$source]) ? (int) $counts[$source] : 0;

        if ($count > 0) {
            $parts[] = lang(array('string' => $text, 'vars' => array(pg_format_number($count, 0))));
        }
    }

    return implode(', ', $parts);
}

/**
 * The switch review of a group with its counts read: the group's rows that
 * are not rule-made, by source.
 *
 * @param int $group_id
 * @return array|null pg_audience_switch_review(); null on a failed query
 */
function pg_audience_switch_counts($group_id)
{
    $review = pg_audience_switch_review($group_id);
    $result = db_q($review['count']['sql'], $review['count']['params']);

    if (!$result) {
        return null;
    }

    $rows = array();

    while ($row = mysqli_fetch_assoc($result)) {
        $rows[] = $row;
    }

    return pg_audience_switch_review($group_id, $rows);
}

/**
 * Runs the chosen action of the switch review once the switch is saved.
 * 'remove' announces the contacts that leave the group (those with no rule
 * row beside the removed one); 'to_rule' changes no membership, so it
 * announces nothing; the next recompute takes the turned rows as its own.
 *
 * @param int    $group_id
 * @param string $action pg_audience_switch_action()
 * @return bool false on a failed query
 */
function pg_audience_switch_apply($group_id, $action)
{
    if (!in_array($action, array('remove', 'to_rule'), true)) {
        return true;
    }

    $group_id = (int) $group_id;
    $leavers = array();

    if ($action === 'remove') {
        $result = db_q(
            "SELECT DISTINCT other.contact_id FROM contacts_contact_groups_xref AS other"
            . " LEFT JOIN contacts_contact_groups_xref AS by_rule"
            . " ON by_rule.contact_group_id = other.contact_group_id AND by_rule.contact_id = other.contact_id AND by_rule.source = 'rule'"
            . " WHERE other.contact_group_id = ? AND other.source <> 'rule' AND by_rule.contact_id IS NULL",
            array($group_id)
        );

        if (!$result) {
            return false;
        }

        while ($row = mysqli_fetch_row($result)) {
            $leavers[] = (int) $row[0];
        }
    }

    $review = pg_audience_switch_review($group_id);

    foreach ($review[$action] as $query) {
        if (!db_q($query['sql'], $query['params'])) {
            return false;
        }
    }

    if ($leavers) {
        pg_announce_contact_group_members($group_id, array(), $leavers);
    }

    return true;
}

/**
 * Whether the group is still dynamic: read again before each page's write,
 * since a pass can run for its whole budget while the group is switched
 * back to static.
 *
 * @param int $group_id
 * @return bool|null null on a failed query
 */
function pg_audience_still_dynamic($group_id)
{
    $result = db_q("SELECT id FROM contact_groups WHERE id = ? AND kind = 'dynamic'", array((int) $group_id));

    if (!$result) {
        return null;
    }

    return (bool) mysqli_fetch_assoc($result);
}

/**
 * Whether a running pass may write its page: 'static' when the group is no
 * longer filled by rules, 'changed' when other rules were saved since the
 * pass read them, 'same' otherwise. Pure.
 *
 * @param string|null $stored the group's stored rules, null when it is not dynamic
 * @param array       $rules  the cleaned rules the pass runs
 * @return string
 */
function pg_audience_pass_verdict($stored, array $rules)
{
    if ($stored === null) {
        return 'static';
    }

    return (pg_audience_rules_clean((string) $stored) === $rules) ? 'same' : 'changed';
}

/**
 * pg_audience_pass_verdict() for the group as stored now, read again before
 * each page's write.
 *
 * @param int   $group_id
 * @param array $rules the cleaned rules the pass runs
 * @return string|null null on a failed query
 */
function pg_audience_pass_check($group_id, array $rules)
{
    $result = db_q("SELECT rules FROM contact_groups WHERE id = ? AND kind = 'dynamic'", array((int) $group_id));

    if (!$result) {
        return null;
    }

    $row = mysqli_fetch_assoc($result);

    return pg_audience_pass_verdict($row ? (string) $row['rules'] : null, $rules);
}

/**
 * What a pass answers when the rules changed under it: not done and nothing
 * changed, so the general job ends its turn and Refresh now asks again; the
 * group stays due for the new rules' pass. Pure.
 *
 * @return array
 */
function pg_audience_restarted_answer()
{
    return array('done' => false, 'added' => 0, 'removed' => 0, 'cursor' => 0, 'restarted' => true);
}

/**
 * Writes one page's change into the xref.
 *
 * @param int   $group_id
 * @param array $diff pg_audience_diff()
 * @return bool false on a failed write
 */
function pg_audience_write($group_id, array $diff)
{
    foreach (pg_audience_write_queries($group_id, $diff) as $query) {
        if (!db_q($query['sql'], $query['params'])) {
            return false;
        }
    }

    return true;
}

/**
 * After a page: 'done' when it was the last, 'stop' when the budget is
 * spent (the cursor keeps the place), else 'next'. Pure.
 *
 * @param bool  $last
 * @param float $elapsed seconds
 * @param int   $budget  seconds
 * @return string
 */
function pg_audience_next_step($last, $elapsed, $budget)
{
    if ($last) {
        return 'done';
    }

    return ((float) $elapsed >= (float) $budget) ? 'stop' : 'next';
}

/**
 * Recomputes one dynamic group from its cursor, page by page, until the
 * pass ends or $budget seconds are spent. A pass that ends announces its
 * whole change once (contact_group.members_changed), stamps computed_at and
 * puts the cursor back to 0; one that stops keeps its cursor and the ids
 * changed so far for the next call.
 *
 * @param int $group_id
 * @param int $budget seconds
 * @return array|null array('done' => bool, 'added' => int, 'removed' => int,
 *               'cursor' => int); null when the group is not (or stops being) a dynamic one
 *               or a query failed
 */
function pg_audience_recompute($group_id, $budget)
{
    if (!pg_audience_ready()) {
        return null;
    }

    // While the shop moves to another base currency, "Total spent" would
    // compare orders and a bound of two bases.
    if (pg_base_move_waits('orders')) {
        return pg_audience_busy_answer();
    }

    $group_id = (int) $group_id;

    // One pass of a group at a time: the job's tick, Refresh now and the
    // API's refresh would otherwise read the same page and both insert its
    // new rule rows (the xref has no unique key). The cursor is read inside
    // the lock, so the second run goes on from where the first one stopped.
    // Only a plain 0 means another run holds it; a server that cannot answer
    // runs without the lock.
    $database = defined('DB_DATABASE') ? DB_DATABASE . '@' . (defined('DB_HOST') ? DB_HOST : '') : (string) db_value('SELECT DATABASE()');
    $lock = pg_audience_lock_name($group_id, $database);
    $got = db_value("SELECT GET_LOCK('" . $lock . "', 0)");

    if (($got !== null) && ($got !== false) && ((string) $got === '0')) {
        return pg_audience_busy_answer();
    }

    $run = pg_audience_recompute_pass($group_id, $budget);

    db_value("SELECT RELEASE_LOCK('" . $lock . "')");

    return $run;
}

/**
 * The name of a group's recompute lock. GET_LOCK names belong to the whole
 * database server, so the database is part of the name; hashed, so the name
 * stays within the 64 characters a lock name may have. Pure.
 *
 * @param int    $group_id
 * @param string $database the database and its host
 * @return string
 */
function pg_audience_lock_name($group_id, $database)
{
    return 'pg_audience_' . md5((string) $database) . '_' . (int) $group_id;
}

/**
 * What a recompute answers when another run holds the group: not done and
 * nothing changed, so the general job ends its turn and the screen asks
 * again. Pure.
 *
 * @return array
 */
function pg_audience_busy_answer()
{
    return array('done' => false, 'added' => 0, 'removed' => 0, 'cursor' => 0, 'busy' => true);
}

/**
 * What Refresh now answers for one run: the run's counts, the group's
 * members, and wait when the run did nothing because another run holds the
 * group or the rules changed under it, so the screen waits before it asks
 * again rather than sending request after request while the general job
 * finishes its turn. Pure.
 *
 * @param array $run    pg_audience_recompute()
 * @param mixed $members the group's member count
 * @return array
 */
function pg_audience_refresh_answer(array $run, $members)
{
    return array(
        'status' => 'success',
        'done' => !empty($run['done']),
        'added' => (int) ($run['added'] ?? 0),
        'removed' => (int) ($run['removed'] ?? 0),
        'members' => (int) $members,
        'wait' => !empty($run['busy']) || !empty($run['restarted']),
    );
}

/**
 * The pass of pg_audience_recompute(), run while its lock is held.
 *
 * @param int $group_id
 * @param int $budget seconds
 * @return array|null
 */
function pg_audience_recompute_pass($group_id, $budget)
{
    $group_id = (int) $group_id;
    $result = db_q("SELECT name, rules, compute_cursor FROM contact_groups WHERE id = ? AND kind = 'dynamic'", array($group_id));
    $group = $result ? mysqli_fetch_assoc($result) : null;

    if (!$group) {
        return null;
    }

    $rules = pg_audience_rules_clean((string) $group['rules']);

    // A rule that leans on the group itself never settles; stored before the
    // save refused it, it is a failed run and writes nothing.
    if (pg_audience_rules_refs($rules)['contact_group']) {
        $stored = pg_audience_dynamic_rules();

        if (($stored === null) || pg_audience_group_loops($group_id, $rules, $stored)) {
            return null;
        }
    }

    $cursor = (int) $group['compute_cursor'];
    $state = ($cursor > 0) ? pg_audience_state_read($group_id) : array('added' => array(), 'removed' => array());
    $started = microtime(true);
    $now = time();
    $done = false;

    while (true) {
        $page = pg_audience_page_end($cursor);

        if ($page === null) {
            return null;
        }

        $range = array($group_id, $cursor, $page['upto']);
        $select = pg_audience_sql_page($rules, $cursor, $page['upto'], $now);
        $selected = pg_audience_ids($select['sql'], $select['params']);
        $by_rule = pg_audience_ids("SELECT contact_id FROM contacts_contact_groups_xref WHERE contact_group_id = ? AND source = 'rule' AND contact_id > ? AND contact_id <= ?", $range);
        $by_other = pg_audience_ids("SELECT contact_id FROM contacts_contact_groups_xref WHERE contact_group_id = ? AND source <> 'rule' AND contact_id > ? AND contact_id <= ?", $range);

        if (($selected === null) || ($by_rule === null) || ($by_other === null)) {
            return null;
        }

        $diff = pg_audience_diff($selected, $by_rule, $by_other);
        $check = pg_audience_pass_check($group_id, $rules);

        if ($check === 'static') {
            // Switched back to static mid-pass: end without writing or
            // announcing, and leave no cursor or state for a later switch.
            db_q('UPDATE contact_groups SET compute_cursor = 0 WHERE id = ?', array($group_id));
            pg_audience_state_write($group_id, null);
            return null;
        }

        if ($check === 'changed') {
            // New rules were saved mid-pass: the save put the cursor back to
            // 0 and made the group due. End without writing this page or
            // stamping the group, so the next run starts the new rules' pass.
            return pg_audience_restarted_answer();
        }

        if (($check === null) || !pg_audience_write($group_id, $diff)) {
            return null;
        }

        $state['added'] = array_merge($state['added'], $diff['add']);
        $state['removed'] = array_merge($state['removed'], $diff['remove']);

        $next = pg_audience_next_step($page['last'], microtime(true) - $started, $budget);

        if ($next === 'done') {
            $done = true;
            break;
        }

        $cursor = $page['upto'];

        if ($next === 'stop') {
            break;
        }
    }

    if ($done) {
        db_q('UPDATE contact_groups SET computed_at = ?, compute_cursor = 0 WHERE id = ?', array($now, $group_id));
        pg_audience_state_write($group_id, null);

        if ($state['added'] || $state['removed']) {
            pg_announce_contact_group_members($group_id, $state['added'], $state['removed'], (string) $group['name']);
        }
    } else {
        db_q('UPDATE contact_groups SET compute_cursor = ? WHERE id = ?', array($cursor, $group_id));
        pg_audience_state_write($group_id, $state);
    }

    return array('done' => $done, 'added' => count($state['added']), 'removed' => count($state['removed']), 'cursor' => $done ? 0 : $cursor);
}

/**
 * The dynamic groups due, the one waiting longest first: a pass under way
 * (a cursor) before the others, then by computed_at. Pure: the WHERE and
 * ORDER BY with their values.
 *
 * @param int $now
 * @return array array('sql', 'params')
 */
function pg_audience_due_sql($now)
{
    return array(
        'sql' => "SELECT id FROM contact_groups WHERE kind = 'dynamic' AND (compute_cursor > 0 OR computed_at <= ?)"
            . ' ORDER BY (compute_cursor > 0) DESC, computed_at, id',
        'params' => array((int) $now - PG_AUDIENCE_INTERVAL),
    );
}

/**
 * The general job's part: recomputes the due dynamic groups, the oldest
 * run first, within $budget seconds of the tick (and what is left of it).
 *
 * @param int $budget
 * @return array array('groups' => int, 'added' => int, 'removed' => int)
 */
function pg_audience_job_run($budget = PG_AUDIENCE_TICK_SECONDS)
{
    $totals = array('groups' => 0, 'added' => 0, 'removed' => 0);

    if (!pg_audience_ready()) {
        return $totals;
    }

    if (function_exists('pg_cron_time_left')) {
        $budget = min((int) $budget, pg_cron_time_left((int) $budget));
    }

    $started = microtime(true);
    $due = pg_audience_due_sql(time());
    $ids = pg_audience_ids($due['sql'], $due['params']);

    foreach ((array) $ids as $group_id) {
        $left = (int) floor($budget - (microtime(true) - $started));

        if ($left < 1) {
            break;
        }

        $run = pg_audience_recompute($group_id, $left);

        if ($run === null) {
            // A failed run waits its hour like a finished one, so one broken
            // group does not take the head of every tick.
            db_q('UPDATE contact_groups SET computed_at = ?, compute_cursor = 0 WHERE id = ?', array(time(), (int) $group_id));
            pg_audience_state_write($group_id, null);
            continue;
        }

        if ($run['done']) {
            $totals['groups']++;
            $totals['added'] += $run['added'];
            $totals['removed'] += $run['removed'];
        } else {
            break;
        }
    }

    return $totals;
}

// The rule editor (AU3): edit_contact_group.php draws the rules from this
// catalogue, posts them as JSON and asks for a count while they change.

/**
 * What the rule editor draws from: every condition with its family, value
 * kind, operators and labels, the families, contact fields, consents and
 * subscription states, the rhythm stages, and the condition cap of a level.
 * 'shop' marks a condition or consent that needs the shop while it is
 * switched off, 'bookings' one about bookings on a site with no booking and
 * no service switched on: the editor offers it only to a row that already has
 * it.
 *
 * @param bool|null $shop_on     null reads the site's switch
 * @param bool|null $bookings_on null reads the site
 * @return array
 */
function pg_audience_editor_data($shop_on = null, $bookings_on = null)
{
    $shop_off = pg_shop_off($shop_on);
    $bookings_off = !pg_audience_bookings_on($bookings_on);
    $operators = pg_audience_operators();
    $conditions = array();

    foreach (pg_audience_conditions() as $key => $entry) {
        $ops = array();

        foreach ($entry['ops'] as $op) {
            $ops[] = array('op' => $op, 'label' => $operators[$op]);
        }

        $conditions[] = array(
            'key' => $key,
            'label' => $entry['label'],
            'family' => $entry['family'],
            'value' => $entry['value'],
            'window' => !empty($entry['window']),
            'service' => !empty($entry['service']),
            'shop' => $shop_off && !empty($entry['shop']),
            'bookings' => $bookings_off && ($entry['family'] === 'bookings'),
            'ops' => $ops,
        );
    }

    $options = function (array $list) {
        $out = array();

        foreach ($list as $id => $label) {
            $out[] = array('id' => (string) $id, 'text' => (string) $label);
        }

        return $out;
    };

    $statuses = array();

    foreach (pg_audience_subscription_statuses() as $status) {
        $statuses[] = array('id' => $status, 'text' => function_exists('pg_subscription_customer_status_label') ? pg_subscription_customer_status_label($status) : $status);
    }

    $consents = array();

    foreach ($options(pg_audience_consents()) as $consent) {
        $consents[] = $consent + array('shop' => $shop_off && in_array($consent['id'], pg_audience_shop_consents(), true));
    }

    return array(
        'conditions' => $conditions,
        'families' => array(
            'contact' => lang('Contact'),
            'consent' => lang('Consent'),
            'membership' => lang('Membership'),
            'orders' => lang('Orders'),
            'returns' => lang('Returns'),
            'subscriptions' => lang('Subscriptions'),
            'forms' => lang('Forms'),
            'bookings' => lang('Bookings'),
            'visits' => lang('Visits'),
            'interest' => lang('Interest'),
            'feedback' => lang('Surveys'),
            'groups' => lang('Contact Groups'),
        ),
        'fields' => $options(pg_audience_contact_fields()),
        'consents' => $consents,
        'statuses' => $statuses,
        'stages' => $options(pg_customer_rhythm_stage_labels()),
        'bands' => $options(array('low' => lang('Low'), 'middle' => lang('Middle'), 'high' => lang('High'))),
        'max' => PG_AUDIENCE_MAX_CONDITIONS,
    );
}

/**
 * The record ids a rule set names, by picker kind, each once in the order
 * met (nested sets included): a form answer names its form field.
 *
 * @param mixed $rules
 * @return array kind => int[]
 */
function pg_audience_rules_refs($rules)
{
    $refs = array('product' => array(), 'product_group' => array(), 'folder' => array(), 'contact_group' => array(), 'form' => array(), 'form_field' => array(), 'booking_service' => array());
    $catalogue = pg_audience_conditions();
    $walk = function (array $level) use (&$walk, &$refs, $catalogue) {
        foreach ($level['conditions'] as $condition) {
            if (isset($condition['conditions'])) {
                $walk($condition);
                continue;
            }

            $kind = $catalogue[$condition['key']]['value'];
            $id = ($kind === 'form_field') ? $condition['field'] : ($condition['value'] ?? null);

            if (isset($condition['service'])) {
                $kind = 'booking_service';
                $id = $condition['service'];
            }

            if (isset($refs[$kind]) && !in_array($id, $refs[$kind], true)) {
                $refs[$kind][] = $id;
            }
        }
    };

    $walk(pg_audience_rules_clean($rules));

    return $refs;
}

/**
 * Whether a group's rules reach the group itself through "Contact group"
 * conditions, directly or through other groups filled by rules. Such a rule
 * never settles: "not in this group" adds every contact on one pass and
 * removes them on the next, starting the "joined" triggers each time. Pure.
 *
 * @param int   $group_id
 * @param mixed $rules          the group's rules
 * @param array $rules_by_group the stored rules of the groups filled by
 *                              rules, id => rules; the group's own entry is
 *                              not read ($rules stands for it)
 * @return bool
 */
function pg_audience_group_loops($group_id, $rules, array $rules_by_group)
{
    $group_id = (int) $group_id;
    $seen = array();
    $queue = pg_audience_rules_refs($rules)['contact_group'];

    while ($queue) {
        $id = (int) array_shift($queue);

        if ($id === $group_id) {
            return true;
        }

        if (isset($seen[$id]) || !isset($rules_by_group[$id])) {
            continue;
        }

        $seen[$id] = true;
        $queue = array_merge($queue, pg_audience_rules_refs($rules_by_group[$id])['contact_group']);
    }

    return false;
}

/**
 * The stored rules of every group filled by rules, id => JSON text, for
 * pg_audience_group_loops(); null on a failed query.
 *
 * @return array|null
 */
function pg_audience_dynamic_rules()
{
    $result = db_q("SELECT id, rules FROM contact_groups WHERE kind = 'dynamic'", array());

    if (!$result) {
        return null;
    }

    $map = array();

    while ($row = mysqli_fetch_assoc($result)) {
        $map[(int) $row['id']] = (string) $row['rules'];
    }

    return $map;
}

/**
 * The kind and rules a save of the contact group form writes: 'dynamic'
 * only when the switch is on; the rules are cleaned and kept either way, so
 * a group switched back to static keeps them for a later switch. 'count' is
 * the number of conditions left at the top level.
 *
 * @param array $post
 * @return array array('kind', 'rules' => JSON text, 'count')
 */
function pg_audience_editor_posted(array $post)
{
    $kind = (isset($post['kind']) && ($post['kind'] === 'dynamic')) ? 'dynamic' : 'static';
    $rules = pg_audience_rules_clean(isset($post['rules']) && is_string($post['rules']) ? $post['rules'] : array());

    return array(
        'kind' => $kind,
        'rules' => json_encode($rules, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        'count' => count($rules['conditions']),
    );
}

/**
 * Where a rule set that did not come from the editor would lose something in
 * pg_audience_rules_clean(): the first condition it would drop, as
 * "conditions[1].conditions[0]", or "match" or "conditions" when that part is
 * not one; '' when all of it is kept. A dropped condition would leave a rule
 * that selects other contacts than the ones asked for. Pure.
 *
 * @param mixed  $rules
 * @param string $path  the level's own place, '' for the top
 * @return string
 */
function pg_audience_rules_lost($rules, $path = '')
{
    $at = ($path === '') ? '' : $path . '.';

    if (!is_array($rules) || !isset($rules['conditions']) || !is_array($rules['conditions'])) {
        return $at . 'conditions';
    }

    if (isset($rules['match']) && !in_array($rules['match'], array('all', 'any'), true)) {
        return $at . 'match';
    }

    foreach (array_values($rules['conditions']) as $i => $condition) {
        $here = $at . 'conditions[' . $i . ']';

        if (($i >= PG_AUDIENCE_MAX_CONDITIONS) || !is_array($condition)) {
            return $here;
        }

        if (!isset($condition['conditions'])) {
            $clean = pg_audience_condition_clean($condition);

            // A text is cut to its longest too: a shorter one matches others.
            if (($clean === null) || (isset($clean['value']) && is_string($clean['value'])
                && ($clean['value'] !== trim(preg_replace('/[\x00-\x1F\x7F]+/u', ' ', (string) $condition['value']))))) {
                return $here;
            }

            // A service on a condition that takes none would be dropped and
            // the rule would count every service.
            if (isset($condition['service']) && ($condition['service'] !== '') && !isset($clean['service'])) {
                return $here;
            }

            continue;
        }

        if (($path !== '') || ($condition['conditions'] === array())) {
            return $here;
        }

        $lost = pg_audience_rules_lost($condition, $here);

        if ($lost !== '') {
            return $lost;
        }
    }

    return '';
}

/**
 * Why a contact group may not be saved with these rules: filled by rules with
 * no condition, a condition that needs the shop added while the shop is off,
 * one about bookings added on a site with no booking and no service switched
 * on, a rule that reaches the group itself. The group's screen and the Site
 * API ask here before they write. Pure.
 *
 * @param int       $id             the group, 0 for a new one
 * @param array     $posted         pg_audience_editor_posted()
 * @param mixed     $stored         the group's stored rules, '' for none
 * @param array     $rules_by_group pg_audience_dynamic_rules()
 * @param bool|null $shop_on        null reads the site's switch
 * @param bool|null $bookings_on    null reads the site
 * @return string[] the refusals in the panel's language; empty when it may
 */
function pg_audience_save_refusals($id, array $posted, $stored, array $rules_by_group, $shop_on = null, $bookings_on = null)
{
    $refusals = array();
    $dynamic = ($posted['kind'] === 'dynamic');

    if ($dynamic && ($posted['count'] === 0)) {
        $refusals[] = lang('Add at least one condition, or turn off Fill this group by rules.');
    }

    // The conditions the group already has stay while the shop is off.
    if (pg_audience_shop_refused($posted['rules'], $stored, $shop_on)) {
        $refusals[] = lang('E-commerce is not enabled on this site.');
    }

    if (pg_audience_marked_added($posted['rules'], $stored, 'bookings') && !pg_audience_bookings_on($bookings_on)) {
        $refusals[] = lang('This site has no booking and no service switched on: switch a service on in Site Settings › Bookings to use a rule about bookings.');
    }

    // A rule on the group itself, directly or through another group filled by
    // rules, would add and remove its contacts on every pass.
    if ($dynamic && pg_audience_group_loops($id, $posted['rules'], $rules_by_group)) {
        $refusals[] = lang('A rule cannot use this group itself, directly or through another group filled by rules.');
    }

    return $refusals;
}

/**
 * Write a contact group's kind and rules, once pg_audience_save_refusals()
 * has nothing against them. A group that becomes filled by rules, or whose
 * rules change, is due at the next general job tick (computed_at 0).
 *
 * @param int    $id
 * @param array  $posted pg_audience_editor_posted()
 * @param array  $stored the group's row before the save: kind, rules
 * @param string $action pg_audience_switch_action(), for the rows the group
 *                       had while static; keep touches nothing
 * @return bool false on a failed query
 */
function pg_audience_save($id, array $posted, array $stored, $action = 'keep')
{
    $id = (int) $id;
    $becomes = (($posted['kind'] === 'dynamic') && ($stored['kind'] !== 'dynamic'));
    $due = ($becomes || (($posted['kind'] === 'dynamic') && pg_audience_rules_changed($stored['rules'], $posted['rules'])));

    if (!db_q('UPDATE contact_groups SET kind = ?, rules = ?' . ($due ? ', computed_at = 0' : '') . ' WHERE id = ?', array($posted['kind'], $posted['rules'], $id))) {
        return false;
    }

    // A pass that stopped part-way would go on from its cursor with the old
    // rules' ids: a change of rules or of kind starts the next pass from the
    // first contact with an empty state.
    if (($due || ($posted['kind'] !== $stored['kind'])) && !pg_audience_pass_restart($id)) {
        return false;
    }

    return !$becomes || pg_audience_switch_apply($id, $action);
}

/**
 * How many conditions of a rule set need the shop, or bookings, by condition
 * key (a consent by its value), nested sets included.
 *
 * @param mixed  $rules
 * @param string $needs shop or bookings
 * @return array key => int
 */
function pg_audience_marked_conditions($rules, $needs)
{
    $found = array();
    $catalogue = pg_audience_conditions();
    $walk = function (array $level) use (&$walk, &$found, $catalogue, $needs) {
        foreach ($level['conditions'] as $condition) {
            if (isset($condition['conditions'])) {
                $walk($condition);
                continue;
            }

            $key = $condition['key'];

            if ($needs === 'bookings') {
                $marked = ($catalogue[$key]['family'] === 'bookings');
            } elseif (($key === 'consent') && in_array($condition['value'], pg_audience_shop_consents(), true)) {
                $key = $condition['value'];
                $marked = true;
            } else {
                $marked = !empty($catalogue[$key]['shop']);
            }

            if (!$marked) {
                continue;
            }

            $found[$key] = ($found[$key] ?? 0) + 1;
        }
    };

    $walk(pg_audience_rules_clean($rules));

    return $found;
}

/**
 * Whether a save is refused because it adds a condition that needs the shop
 * while the shop is switched off. The conditions the stored rules already
 * have may stay, change their value or move.
 *
 * @param mixed     $rules   the rules sent
 * @param mixed     $stored  the group's stored rules, '' or null for none
 * @param bool|null $shop_on null reads the site's switch
 * @return bool
 */
function pg_audience_shop_refused($rules, $stored, $shop_on = null)
{
    return pg_shop_off($shop_on) && pg_audience_marked_added($rules, $stored, 'shop');
}

/**
 * Whether a rule set has more conditions that need the shop, or bookings, of
 * one key than the stored rules have.
 *
 * @param mixed  $rules  the rules sent
 * @param mixed  $stored the group's stored rules, '' or null for none
 * @param string $needs  shop or bookings
 * @return bool
 */
function pg_audience_marked_added($rules, $stored, $needs)
{
    $had = pg_audience_marked_conditions($stored, $needs);

    foreach (pg_audience_marked_conditions($rules, $needs) as $key => $count) {
        if ($count > ($had[$key] ?? 0)) {
            return true;
        }
    }

    return false;
}

/**
 * Whether two stored rule sets select differently, compared in their
 * cleaned shape (key order and dropped keys do not count).
 *
 * @param mixed $old
 * @param mixed $new
 * @return bool
 */
function pg_audience_rules_changed($old, $new)
{
    return pg_audience_rules_clean((string) $old) !== pg_audience_rules_clean((string) $new);
}

/**
 * The count line of the editor: exact under 100, rounded above ("about
 * 1,240 contacts"), '' when there is no count.
 *
 * @param int|null $count
 * @return string
 */
function pg_audience_count_text($count)
{
    if ($count === null) {
        return '';
    }

    $count = max(0, (int) $count);

    if ($count === 0) {
        return lang('No contacts');
    }

    if ($count === 1) {
        return lang('1 contact');
    }

    if ($count < 100) {
        return lang(array('string' => '{var:1} contacts', 'vars' => array(pg_format_number($count, 0))));
    }

    $step = ($count < 10000) ? 10 : (($count < 100000) ? 100 : 1000);

    return lang(array('string' => 'about {var:1} contacts', 'vars' => array(pg_format_number(round($count / $step) * $step, 0))));
}

/**
 * The names of the records a rule set names, for the editor's pickers to
 * show a stored choice: kind => array(id => text).
 *
 * @param mixed $rules
 * @return array
 */
function pg_audience_ref_labels($rules)
{
    $labels = array();

    foreach (pg_audience_rules_refs($rules) as $kind => $ids) {
        $labels[$kind] = array();

        if (!$ids) {
            continue;
        }

        $marks = implode(', ', array_fill(0, count($ids), '?'));

        foreach (pg_audience_picker_rows($kind, 'id IN (' . $marks . ')', $ids, count($ids)) as $row) {
            $labels[$kind][(string) $row['id']] = $row['text'];
        }
    }

    return $labels;
}

/**
 * The editor's picker search: up to 20 records of one kind whose name
 * contains the text, as {id, text}.
 *
 * @param string $kind product, product_group, folder, contact_group, form, form_field or booking_service
 * @param string $q
 * @return array
 */
function pg_audience_picker_search($kind, $q)
{
    $q = pg_audience_text($q);

    if ($q === '') {
        return array();
    }

    return pg_audience_picker_rows($kind, 'name LIKE ?', array(pg_list_like_pattern($q)), 20);
}

/**
 * Rows {id, text} of one picker kind matching a condition on the kind's
 * `id` and `name` columns (both given by a derived table, so the condition
 * reads the same for every kind).
 *
 * @param string $kind
 * @param string $where  on id and name, with ? placeholders
 * @param array  $params
 * @param int    $limit
 * @return array
 */
function pg_audience_picker_rows($kind, $where, array $params, $limit)
{
    switch ($kind) {
        case 'product':
            $from = "SELECT id, TRIM(CONCAT(short_description, ' (', name, ')')) AS name FROM products";
            break;
        case 'product_group':
            $from = "SELECT id, TRIM(CONCAT(name, IF(short_description <> '', CONCAT(' - ', short_description), ''))) AS name FROM product_groups";
            break;
        case 'folder':
            // Not the site's root folder, which is no interest
            // (pg_lead_interest_topics()).
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/folder_hidden.php');
            $from = 'SELECT folder_id AS id, folder_name AS name FROM folder WHERE folder_parent <> 0' . pg_folders_hidden_sql('folder_id');
            break;
        case 'contact_group':
            $from = 'SELECT id, name FROM contact_groups';
            break;
        case 'form':
            $from = "SELECT custom_form_pages.page_id AS id, IF(custom_form_pages.form_name <> '', custom_form_pages.form_name, page.page_name) AS name"
                . ' FROM custom_form_pages INNER JOIN page ON page.page_id = custom_form_pages.page_id';
            break;
        case 'form_field':
            $from = "SELECT form_fields.id, CONCAT(IF(custom_form_pages.form_name <> '', custom_form_pages.form_name, page.page_name), ': ', IF(form_fields.label <> '', form_fields.label, form_fields.name)) AS name"
                . ' FROM form_fields INNER JOIN custom_form_pages ON custom_form_pages.page_id = form_fields.page_id'
                . ' INNER JOIN page ON page.page_id = form_fields.page_id'
                . " WHERE form_fields.type NOT IN ('information', 'file upload')";
            break;
        case 'booking_service':
            // One switched off too: its past bookings still count.
            $from = 'SELECT id, name FROM booking_services';
            break;
        default:
            return array();
    }

    $result = db_q('SELECT id, name FROM (' . $from . ') AS pick WHERE ' . $where . ' ORDER BY name LIMIT ' . (int) $limit, $params);
    $rows = array();

    while ($result && ($row = mysqli_fetch_assoc($result))) {
        // A folder or a form's page may wait in the Recycle Bin under its
        // parked name.
        $text = in_array($kind, array('folder', 'form'), true) ? pg_row_own_name((string) $row['name'], $row['id']) : (string) $row['name'];
        $rows[] = array('id' => (int) $row['id'], 'text' => $text);
    }

    return $rows;
}
