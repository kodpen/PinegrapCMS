<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

// A module of functions.php: the record values a system widget may show
// beyond its own tokens, read from one allow-list per entity (product, ...).
//
// Loaded by functions.php through require_once, never on its own.
if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// The allow-list of an entity: token => array(column, kind[, options]). A
// token on it is never taken off again: a page that bound it would go empty.
// Secrets and staff-only columns (notes, BCC address, commission, code, SEO
// analysis, marketplace and accounting ids, who created or edited a record)
// are never listed.
//
// Kinds, all read by pg_sw_entity_value():
//   text        the column as written (shop text, translated with the page)
//   measure     a weight or a size kept in pounds or inches, in the site's
//               Units choice (pg_sw_entity_measure()); zero gives ''
//   count       a whole number; zero gives ''
//   number      a whole number, zero included ('0' places left)
//   money       integer minor units; zero gives '', else the visitor's money text
//   rate        a percentage column that may be NULL (no rate of its own): ''
//   day         a DATE column ('YYYY-MM-DD') as a date in $ctx['date_format'];
//               '0000-00-00' gives ''
//   stamp       a unix time stamp as a date in $ctx['date_format'] (or through
//               $ctx['format_stamp'], a callable taking the stamp); 0 gives ''
//   period      a recurring product's payment period, as translated words
//   recurrence  a calendar event's recurrence type, as translated words
//   refund      an order's refund status, as translated words
//   place       an address type (residential, business), as translated words
//   yesno       '1' or '' (a condition reads it; never shown as text)
// Options: 'when' => columns that must all be non-zero, else the value is '';
// 'filled' => text columns that must all hold something ('0' counts);
// 'is' => the value that means yes (yesno), else any non-zero value does;
// 'unit' => a measure is written with its unit;
// 'from' => the table the reader takes the column from, when not the entity's.
function pg_sw_entity_fields($entity)
{
    if ($entity === 'product') {
        return array(
            '__keywords'            => array('keywords', 'text'),
            '__length'              => array('length', 'measure'),
            '__length_with_unit'    => array('length', 'measure', array('unit' => true)),
            '__width'               => array('width', 'measure'),
            '__width_with_unit'     => array('width', 'measure', array('unit' => true)),
            '__height'              => array('height', 'measure'),
            '__height_with_unit'    => array('height', 'measure', array('unit' => true)),
            '__minimum_quantity'    => array('minimum_quantity', 'count'),
            '__maximum_quantity'    => array('maximum_quantity', 'count'),
            '__preparation_days'    => array('preparation_time', 'count'),
            '__extra_shipping_cost' => array('extra_shipping_cost', 'money'),
            '__vat_rate'            => array('tax_rate', 'rate'),
            '__payment_period'      => array('payment_period', 'period', array('when' => array('recurring'))),
            '__number_of_payments'  => array('number_of_payments', 'count', array('when' => array('recurring'))),
            '__is_free_shipping'    => array('free_shipping', 'yesno'),
            '__is_gift_card'        => array('gift_card', 'yesno'),
            '__is_donation'         => array('selection_type', 'yesno', array('is' => 'donation')),
        );
    }

    // A get_calendar_event() row with pg_sw_entity_event_read()'s columns.
    if ($entity === 'calendar_event') {
        return array(
            '__event_spots_left'        => array('number_of_remaining_spots', 'number', array('when' => array('reservations', 'limit_reservations'))),
            '__event_updated_date'      => array('last_modified_timestamp', 'stamp'),
            '__event_reservation_price' => array('product_price', 'money', array('when' => array('reservations'))),
            '__event_recurrence'        => array('recurrence_type', 'recurrence', array('when' => array('recurrence'))),
            '__event_reservations_open' => array('reservations', 'yesno'),
            '__event_spots_limited'     => array('limit_reservations', 'yesno', array('when' => array('reservations'))),
            '__event_is_recurring'      => array('recurrence', 'yesno'),
        );
    }

    // A forms row with its form's custom_form_pages.quiz as 'quiz' and the
    // public values of pg_sw_entity_post_values() and the author's name as
    // 'post_author'. Only the record's own view offers these: a list would
    // show other people's scores. The post values are what the record's page
    // already shows anybody (its title, summary and share picture, when it
    // was sent, who wrote it); the submitter's e-mail, IP and staff notes
    // stay off.
    if ($entity === 'form_record') {
        return array(
            '__quiz_score'   => array('quiz_score', 'number', array('when' => array('quiz'))),
            '__post_title'   => array('post_title', 'text'),
            '__post_date'    => array('submitted_timestamp', 'stamp'),
            '__post_summary' => array('post_summary', 'text'),
            '__post_image'   => array('post_image', 'text'),
            '__post_author'  => array('post_author', 'text'),
        );
    }

    // A pg_sw_entity_order_read() row. Only the order's own view and its
    // receipt e-mail offer these: the owner sees what the classic receipt
    // showed them. Card details, IP, referrer, UTM codes, notes, commission
    // and accounting or marketplace ids stay off.
    if ($entity === 'order') {
        return array(
            '__order_po_number'            => array('po_number', 'text'),
            '__order_custom_field_1'       => array('custom_field_1', 'text'),
            '__order_custom_field_1_label' => array('custom_field_1_label', 'text', array('filled' => array('custom_field_1'), 'from' => 'billing_information_pages')),
            '__order_custom_field_2'       => array('custom_field_2', 'text'),
            '__order_custom_field_2_label' => array('custom_field_2_label', 'text', array('filled' => array('custom_field_2'), 'from' => 'billing_information_pages')),
            '__billing_fax'                => array('billing_fax_number', 'text'),
            '__order_gift_card_discount'   => array('gift_card_discount', 'money'),
            '__order_currency'             => array('currency_code', 'text'),
            '__order_paid_date'            => array('paid_at', 'stamp'),
            '__order_cancelled_date'       => array('cancelled_at', 'stamp'),
            '__order_cancellation_reason'  => array('cancellation_reason', 'text', array('when' => array('cancelled_at'))),
            '__order_refund_status'        => array('refund_status', 'refund'),
            '__order_refunded_amount'      => array('refunded_amount', 'money'),
            '__order_refunded_date'        => array('refunded_at', 'stamp'),
            '__order_is_tax_exempt'        => array('tax_exempt', 'yesno'),
            '__order_vat_note'             => array('vat_note', 'text', array('from' => 'pg_vat_customer_billing()')),
        );
    }

    // An order_items row with pg_sw_entity_order_line_event()'s columns, in
    // the order view's item loop (the owner's own order). The line's product
    // values come from the 'product' list beside these.
    if ($entity === 'order_line') {
        return array(
            '__item_shipped_qty'         => array('shipped_quantity', 'number', array('when' => array('show_shipped_quantity'))),
            '__item_vat'                 => array('tax_total', 'money'),
            '__item_payment_period'      => array('recurring_payment_period', 'period', array('when' => array('recurring_payment_period'))),
            '__item_payment_count'       => array('recurring_number_of_payments', 'count', array('when' => array('recurring_payment_period'))),
            '__item_first_payment_date'  => array('recurring_start_date', 'day', array('when' => array('recurring_payment_period'))),
            '__item_event_name'          => array('event_name', 'text', array('from' => 'calendar_events')),
            '__item_event_date'          => array('event_date', 'text', array('from' => 'calendar_events')),
            '__item_added_by_offer'      => array('added_by_offer', 'yesno'),
            '__item_discounted_by_offer' => array('discounted_by_offer', 'yesno'),
        );
    }

    // A pg_sw_entity_account_read() row: the signed-in member's own account
    // (my account, profile, login region) or the addressee of an account
    // e-mail. Password and hint, session and secret keys, device PIN, roles
    // and rights, staff notes and accounting ids stay off.
    if ($entity === 'account') {
        return array(
            '__member_reward_points'    => array('user_reward_points', 'number'),
            '__member_expiry_date'      => array('expiration_date', 'day'),
            '__member_salutation'       => array('salutation', 'text'),
            '__member_nickname'         => array('nickname', 'text'),
            '__member_company'          => array('company', 'text'),
            '__member_job_title'        => array('title', 'text'),
            '__member_website'          => array('website', 'text'),
            '__member_mobile_phone'     => array('mobile_phone', 'text'),
            '__member_business_phone'   => array('business_phone', 'text'),
            '__member_home_phone'       => array('home_phone', 'text'),
            '__member_business_city'    => array('business_city', 'text'),
            '__member_business_country' => array('business_country', 'text'),
            '__member_time_zone'        => array('timezone', 'text'),
            '__member_tax_number'       => array('tax_number', 'text'),
            '__member_tax_office'       => array('tax_office', 'text'),
            '__member_affiliate_code'   => array('affiliate_code', 'text', array('when' => array('affiliate_approved'))),
        );
    }

    // A ship_tos row: a recipient of the order, in the order view and its
    // receipt e-mail (the owner's own order). Its name and address lines are
    // the order view's own __shipping_ tokens; these are the rest of the
    // allow-list. The shipping cost, zone, offer and package data stay off.
    if ($entity === 'ship_to') {
        return array(
            '__ship_to_name'            => array('ship_to_name', 'text'),
            '__shipping_salutation'     => array('salutation', 'text'),
            '__shipping_address_type'   => array('address_type', 'place'),
            '__shipping_ship_date'      => array('ship_date', 'day'),
            '__shipping_delivered_date' => array('delivery_date', 'day'),
        );
    }

    // An address_book row with its country's name as 'country': a recipient
    // the signed-in member saved, in the address book's row loop. Its
    // ship-to name, full name, company, phone and one-line address are the
    // widget's own __recipient_ tokens.
    if ($entity === 'address_book') {
        return array(
            '__recipient_salutation'   => array('salutation', 'text'),
            '__recipient_first_name'   => array('first_name', 'text'),
            '__recipient_last_name'    => array('last_name', 'text'),
            '__recipient_address_1'    => array('address_1', 'text'),
            '__recipient_address_2'    => array('address_2', 'text'),
            '__recipient_city'         => array('city', 'text'),
            '__recipient_state'        => array('state', 'text'),
            '__recipient_zip'          => array('zip_code', 'text'),
            '__recipient_country'      => array('country', 'text'),
            '__recipient_address_type' => array('address_type', 'place'),
        );
    }

    return array();
}

// The columns the allow-list reads, as a SELECT list of `$alias.column`
// with a leading comma, for a query that already selects the row. A column
// a migration added and this database lacks is selected as NULL under its
// own name, so the value reads as empty.
function pg_sw_entity_select($entity, $alias)
{
    $tables = array('product' => 'products', 'order_line' => 'order_items', 'ship_to' => 'ship_tos');
    $table = isset($tables[$entity]) ? $tables[$entity] : '';
    if ($table === '') return '';

    // The event and the order's currency of an order line are read by
    // pg_sw_entity_order_line_event().
    $columns = ($entity === 'order_line') ? array('order_id' => true, 'calendar_event_id' => true, 'recurrence_number' => true) : array();
    foreach (pg_sw_entity_fields($entity) as $spec) {
        if (isset($spec[2]['from'])) continue;
        $columns[$spec[0]] = true;
        foreach (array('when', 'filled') as $option) {
            if (isset($spec[2][$option])) {
                foreach ($spec[2][$option] as $gate) $columns[$gate] = true;
            }
        }
    }

    $sql = '';
    foreach (array_keys($columns) as $column) {
        $added = ($column === 'tax_rate' || $column === 'tax_total');
        $sql .= ($added && !pg_schema_has($table, $column))
            ? ', NULL AS ' . $column
            : ', ' . $alias . '.' . $column;
    }

    return $sql;
}

// The words of a payment period (products.payment_period), in the
// interface language; '' for none or a value the column does not hold.
function pg_sw_entity_period_words($period)
{
    $words = array(
        'Monthly'           => lang('Monthly'),
        'Weekly'            => lang('Weekly'),
        'Every Two Weeks'   => lang('Every Two Weeks'),
        'Twice every Month' => lang('Twice every Month'),
        'Every Four Weeks'  => lang('Every Four Weeks'),
        'Quarterly'         => lang('Quarterly'),
        'Twice every Year'  => lang('Twice every Year'),
        'Yearly'            => lang('Yearly'),
    );

    return isset($words[$period]) ? (string)$words[$period] : '';
}

// The words of a calendar event's recurrence type (calendar_events.
// recurrence_type), in the interface language; '' for none.
function pg_sw_entity_recurrence_words($type)
{
    $words = array(
        'day'   => lang('Daily'),
        'week'  => lang('Weekly'),
        'month' => lang('Monthly'),
        'year'  => lang('Yearly'),
    );

    return isset($words[$type]) ? (string)$words[$type] : '';
}

// The words of an order's refund status (orders.refund_status) as the
// customer reads them, in the interface language; '' for none. A refund
// still to do by hand or one the gateway refused reads "in progress", as
// the cancellation e-mail tells the customer: a failure is the shop's to fix.
// 'partly' is pg_order_refund_state()'s word for some of the money.
function pg_sw_entity_refund_words($status)
{
    if ($status === 'refunded') return (string)lang('Refunded');
    if ($status === 'partly') return (string)lang('Partially refunded');
    if ($status === 'pending' || $status === 'failed' || $status === 'manual_required') return (string)lang('Refund in progress');

    return '';
}

// The words of an address type (ship_tos / address_book.address_type), in
// the interface language; '' for none.
function pg_sw_entity_place_words($type)
{
    if ($type === 'residential') return (string)lang('Residential address');
    if ($type === 'business') return (string)lang('Business address');

    return '';
}

// A number column as plain text: '12.5000' gives '12.5', '0.0000' gives ''.
function pg_sw_entity_number($value)
{
    $text = trim((string)$value);
    if ($text === '' || !is_numeric($text) || (float)$text == 0) return '';
    if (strpos($text, '.') !== false) $text = rtrim(rtrim($text, '0'), '.');

    return $text;
}

// A stored weight (pounds) or size (inches) as a page prints it: in the
// site's Units choice, trailing zeros dropped, with the page's decimal mark
// and, for $with_unit, its unit; '' when none is set. $field is 'weight',
// 'length', 'width' or 'height'. The bare figure stands beside a unit the
// designer typed, so it is not grouped by thousands. $metric and $decimal:
// null for the site's and the page's own.
function pg_sw_entity_measure($value, $field, $with_unit = false, $metric = null, $decimal = null)
{
    if (!is_numeric($value) || (float)$value <= 0) return '';
    if ($metric === null) $metric = pg_site_metric_units();
    if ($decimal === null) $decimal = pg_number_separators()['decimal'];

    if (!$with_unit) {
        $text = pg_sw_entity_number(pg_pb_measure_for_screen($value, $field, $metric));
    } elseif ($field === 'weight') {
        $text = pg_measure_weight_text($value, $metric);
    } else {
        $text = pg_measure_text($value, $field, $metric);
    }

    // The figure's own point alone: a unit may end with one ("pulg.").
    return ($decimal === '.') ? $text : preg_replace('/^(\d+)\.(?=\d)/', '${1}' . $decimal, $text);
}

// A variant's weight and sizes as the page's bindings print them, under the
// names the variant chooser looks for (pg_civ_variants.js): weight,
// weight_with_unit, length, ... One that is not set is '', so the figure of
// the variant shown before is cleared. $row: the stored columns; $metric and
// $decimal as pg_sw_entity_measure().
function pg_sw_entity_variant_measures($row, $metric = null, $decimal = null)
{
    $values = array();

    foreach (array('weight', 'length', 'width', 'height') as $field) {
        $stored = isset($row[$field]) ? $row[$field] : '';
        $values[$field] = pg_sw_entity_measure($stored, $field, false, $metric, $decimal);
        $values[$field . '_with_unit'] = pg_sw_entity_measure($stored, $field, true, $metric, $decimal);
    }

    return $values;
}

// One allow-listed value of $row as plain text, not escaped yet.
// $ctx: currency_symbol (null: the visitor's), date_format (stamp), metric
// (measure; the site's Units choice when absent).
function pg_sw_entity_value($spec, $row, $ctx = array())
{
    $column = $spec[0];
    $kind   = $spec[1];
    $opts   = isset($spec[2]) ? $spec[2] : array();
    $value  = isset($row[$column]) ? $row[$column] : null;

    if (isset($opts['when'])) {
        foreach ($opts['when'] as $gate) {
            if (empty($row[$gate])) return '';
        }
    }
    if (isset($opts['filled'])) {
        foreach ($opts['filled'] as $gate) {
            if (!isset($row[$gate]) || trim((string)$row[$gate]) === '') return '';
        }
    }

    switch ($kind) {
        case 'text':
            return trim((string)$value);
        case 'measure':
            return pg_sw_entity_measure($value, $column, !empty($opts['unit']), isset($ctx['metric']) ? (bool)$ctx['metric'] : null);
        case 'rate':
            return pg_sw_entity_number($value);
        case 'count':
            return ((int)$value > 0) ? (string)(int)$value : '';
        case 'number':
            return ($value === null || $value === '') ? '' : (string)max(0, (int)$value);
        case 'money':
            if ((int)$value <= 0) return '';
            // An order's own amounts, never converted.
            if (pg_sw_entity_money_in_order($row)) return pg_order_money($row, (int)$value, isset($ctx['order_symbol']) ? (string)$ctx['order_symbol'] : '');
            // A product's price in the visitor's market, in its currency already.
            if (($column === 'product_price') && isset($row['product_price_market'])) {
                return pg_shown_money_text((int)$row['product_price_market'], array_key_exists('currency_symbol', $ctx) ? $ctx['currency_symbol'] : null);
            }
            $symbol = array_key_exists('currency_symbol', $ctx) ? $ctx['currency_symbol'] : null;
            $suffix = defined('VISITOR_CURRENCY_CODE_FOR_OUTPUT') ? (string)VISITOR_CURRENCY_CODE_FOR_OUTPUT : '';
            // A product's price as the cart charges it.
            if ($column === 'product_price') $value = pg_market_own_minor((int)$value);
            return pg_money_text(pg_money_converted(pg_visitor_price((int)$value / 100)), $symbol, $suffix);
        case 'stamp':
            if ((int)$value <= 0) return '';
            if (isset($ctx['format_stamp']) && is_callable($ctx['format_stamp'])) return (string)call_user_func($ctx['format_stamp'], (int)$value);
            return date(isset($ctx['date_format']) && $ctx['date_format'] !== '' ? (string)$ctx['date_format'] : 'Y-m-d', (int)$value);
        case 'day':
            $text = trim((string)$value);
            if ($text === '' || strpos($text, '0000-00-00') === 0) return '';
            $ts = strtotime($text);
            if (!$ts) return '';
            if (isset($ctx['format_stamp']) && is_callable($ctx['format_stamp'])) return (string)call_user_func($ctx['format_stamp'], $ts);
            return date(isset($ctx['date_format']) && $ctx['date_format'] !== '' ? (string)$ctx['date_format'] : 'Y-m-d', $ts);
        case 'period':
            return pg_sw_entity_period_words((string)$value);
        case 'recurrence':
            return pg_sw_entity_recurrence_words((string)$value);
        case 'refund':
            return pg_sw_entity_refund_words((string)$value);
        case 'place':
            return pg_sw_entity_place_words((string)$value);
        case 'yesno':
            if (isset($opts['is'])) return ((string)$value === (string)$opts['is']) ? '1' : '';
            return !empty($value) ? '1' : '';
    }

    return '';
}

// Whether $row is an order, or an order line pg_sw_entity_order_line_event()
// gave its order's charged_currency: its amounts print as they are kept
// (pg_order_money()), whatever currency the visitor picked. A catalog row
// keeps the visitor's currency.
function pg_sw_entity_money_in_order($row)
{
    return is_array($row) && isset($row['charged_currency']) && function_exists('pg_order_money');
}

// Every allow-listed value of an entity's $row: token => plain text, not
// escaped yet (the renderer escapes its whole map once).
function pg_sw_entity_values($entity, $row, $ctx = array())
{
    $values = array();
    foreach (pg_sw_entity_fields($entity) as $token => $spec) {
        $values[$token] = is_array($row) ? pg_sw_entity_value($spec, $row, $ctx) : '';
    }

    return $values;
}

// The public values of a form record from its fields' RSS roles
// (form_fields.rss_field): 'post_title' and 'post_summary' as plain text,
// 'post_image' the address of its picture ('' when the media field holds
// none); a field for office use only gives none. $data_rows are the form item
// view's form_data rows (field_name, field_rss, field_type, field_office_use,
// data, file_name); $custom the record's values by
// field name, in the page's language when the widget translates them
// (pg_sw_index_form_data()). Read the way the record's page title, meta
// description and share picture read them.
function pg_sw_entity_post_values($data_rows, $custom)
{
    $out = array('post_title' => '', 'post_summary' => '', 'post_image' => '');
    $roles = array('title' => 'post_title', 'description' => 'post_summary');
    foreach (is_array($data_rows) ? $data_rows : array() as $data_row) {
        if (!empty($data_row['field_office_use'])) continue;
        $role = isset($data_row['field_rss']) ? (string)$data_row['field_rss'] : '';
        if (isset($roles[$role]) && $out[$roles[$role]] === '') {
            // A signature's value is its file's name: no words to read.
            if (isset($data_row['field_type']) && $data_row['field_type'] === 'signature') continue;
            $key = mb_strtolower((string)(isset($data_row['field_name']) ? $data_row['field_name'] : ''), 'UTF-8');
            $text = (isset($custom[$key]['data']) && $key !== '') ? (string)$custom[$key]['data'] : (string)$data_row['data'];
            // Rich text as its words: a block's end is a space, the tags go.
            if (preg_match('/<[a-z\/!]/i', $text)) $text = strip_tags(preg_replace('#<(br|/p|/div|/li|/h[1-6])\b[^>]*>#i', ' ', $text));
            $out[$roles[$role]] = trim(preg_replace('/\s+/u', ' ', html_entity_decode($text, ENT_QUOTES, 'UTF-8')));
        } elseif ($role === 'media' && $out['post_image'] === '') {
            $out['post_image'] = pg_sw_entity_post_image($data_row);
        }
    }

    return $out;
}

// The picture address a media field's row holds: an uploaded image, an
// http(s) address of an image, or the first picture of rich text; ''
// for anything else (a video address, another file).
function pg_sw_entity_post_image($data_row)
{
    $images = array('jpg', 'jpeg', 'png', 'gif', 'webp', 'avif');
    $file = isset($data_row['file_name']) ? (string)$data_row['file_name'] : '';
    if ($file !== '') {
        if (!in_array(mb_strtolower(pathinfo($file, PATHINFO_EXTENSION), 'UTF-8'), $images, true)) return '';
        return (defined('OUTPUT_PATH') ? OUTPUT_PATH : '/') . encode_url_path($file);
    }
    $data = trim((string)(isset($data_row['data']) ? $data_row['data'] : ''));
    if (preg_match('#^https?://\S+$#i', $data)) {
        $ext = mb_strtolower(pathinfo((string)parse_url($data, PHP_URL_PATH), PATHINFO_EXTENSION), 'UTF-8');
        return in_array($ext, $images, true) ? $data : '';
    }
    if (preg_match('/<img[^>]+src\s*=\s*["\']([^"\']+)/i', html_entity_decode($data, ENT_QUOTES, 'UTF-8'), $m)) {
        return preg_match('#^(https?://|/)#i', $m[1]) ? $m[1] : '';
    }

    return '';
}

// The form field types pg_sw_entity_field_values() reads (a plain text area
// only). The designer's twin is SD_PAGE_RECORD_FIELD_TYPES in
// style_designer.js; tests/page_record_fields_designer_test.php keeps them
// equal.
function pg_sw_entity_field_types()
{
    return array('text box', 'text area', 'pick list', 'radio button', 'check box', 'date', 'date and time', 'time');
}

// A form record's fields by name, for the page's record (page_facts.php):
// '__field_<name>' => plain text, the name lowercased and stripped to
// [a-z0-9_] as pg_sw_index_form_data() strips it. The prefix keeps them
// apart from the allow-listed tokens (__post_title). Text box, plain text
// area, pick list, radio button, check box, date, date and time and time
// only: files, rich text, information and e-mail addresses (private, also a
// field that fills the contact's e-mail) and office-use fields stay out. $data_rows and $custom as for
// pg_sw_entity_post_values(); a field with several answers reads them
// joined. A date takes $date_format($type) (the widget's format). Two
// names stripped alike: the first field counts.
function pg_sw_entity_field_values($data_rows, $custom, $date_format = 'pg_sw_default_date_format')
{
    $types = pg_sw_entity_field_types();
    $out = array();
    foreach (is_array($data_rows) ? $data_rows : array() as $data_row) {
        $type = isset($data_row['field_type']) ? (string)$data_row['field_type'] : '';
        if (!in_array($type, $types, true) || !empty($data_row['field_office_use'])) continue;
        // A field that fills the submitter's contact e-mail is private like an e-mail field.
        if (isset($data_row['field_contact']) && (string)$data_row['field_contact'] === 'email_address') continue;
        if ($type === 'text area' && !empty($data_row['field_wysiwyg'])) continue;
        $key = mb_strtolower((string)(isset($data_row['field_name']) ? $data_row['field_name'] : ''), 'UTF-8');
        $name = preg_replace('/[^a-z0-9_]/', '', $key);
        if ($name === '' || isset($out['__field_' . $name])) continue;
        $text = (isset($custom[$key]['data']) && $key !== '') ? (string)$custom[$key]['data'] : (string)$data_row['data'];
        if ($text !== '' && ($type === 'date' || $type === 'date and time' || $type === 'time')) {
            $format = ($type === 'time') ? '' : (string)call_user_func($date_format, $type);
            $text = prepare_form_data_for_output($text, $type, false, $format);
        } elseif (!empty($custom[$key]['duration'])) {
            $text = pg_duration_shown($text, $custom[$key]['duration']);
        }
        $out['__field_' . $name] = $text;
    }

    return $out;
}

// The calendar event columns get_calendar_event() leaves out, for the
// events $ids: id => array(last_modified_timestamp, product_price,
// product_price_market: null outside a market). One query, and one more for
// the products' fixed prices in a market.
function pg_sw_entity_event_read($ids)
{
    $ids = array_values(array_unique(array_filter(array_map('intval', (array)$ids))));
    if (!$ids) return array();

    $out = array();
    $rows = db_items(
        "SELECT calendar_events.id, calendar_events.last_modified_timestamp, products.id AS product_id, products.price AS product_price
         FROM calendar_events
         LEFT JOIN products ON products.id = calendar_events.product_id
         WHERE calendar_events.id IN (" . implode(',', $ids) . ")");
    // Of several kinds of ticket the first on sale that takes a place answers.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/event_ticket_kinds.php');
    $offered = array();
    foreach (pg_event_ticket_kind_rows($ids) as $event_id => $kind_rows) {
        $kind = pg_event_ticket_kind_offered(pg_event_ticket_kinds_of($kind_rows, 0));
        if ($kind) $offered[$event_id] = $kind['product_id'];
    }
    $prices = $offered ? array_column((array)db_items("SELECT id, price FROM products WHERE id IN (" . implode(',', array_unique($offered)) . ")"), 'price', 'id') : array();
    foreach ((array)$rows as $i => $row) {
        if (isset($offered[(int)$row['id']], $prices[$offered[(int)$row['id']]])) {
            $rows[$i]['product_id'] = $offered[(int)$row['id']];
            $rows[$i]['product_price'] = $prices[$offered[(int)$row['id']]];
        }
    }
    pg_market_prices_read(array_column((array)$rows, 'product_id'));
    foreach ((array)$rows as $row) {
        $out[(int)$row['id']] = array(
            'last_modified_timestamp' => (int)$row['last_modified_timestamp'],
            'product_price'           => ($row['product_price'] === null) ? 0 : (int)$row['product_price'],
            'product_price_market'    => ($row['product_price'] === null) ? null : pg_market_visitor_list_price($row['product_id'], $row['product_price']),
        );
    }

    return $out;
}

// The order $id's allow-listed columns, as pg_sw_entity_fields('order')
// reads them; null when there is no such order. One query for the order
// (a column a migration added and this database lacks reads as empty), one
// for the custom field labels: those of the billing information page this
// session passed, else of the site's first billing information page. The
// caller has already checked that the visitor may see the order.
function pg_sw_entity_order_read($id)
{
    $id = (int)$id;
    if ($id <= 0) return null;

    $columns = array();
    foreach (pg_sw_entity_fields('order') as $spec) {
        if (isset($spec[2]['from'])) continue;
        $columns[$spec[0]] = true;
    }

    $select = array();
    foreach (array_keys($columns) as $column) {
        $select[] = pg_schema_has('orders', $column) ? $column : 'NULL AS ' . $column;
    }

    $row = db_item("SELECT " . implode(', ', $select) . " FROM orders WHERE id = '" . $id . "' LIMIT 1");
    if (!is_array($row)) return null;

    // The currency the order's amounts are kept in, which the currency code
    // beside them names too: orders.currency_code is the one the buyer had
    // picked at the checkout.
    $row = pg_order_kept_in($id) + $row;
    $row['currency_code'] = pg_order_amount_currency($row, defined('BASE_CURRENCY_CODE') ? (string)BASE_CURRENCY_CODE : '');

    // Only a cancellation writes a refund status: a refund or a return of an
    // order that stands is told by the money that came back.
    if ((string)$row['refund_status'] === '') $row['refund_status'] = pg_order_refund_state_of($id);

    // Tax-exempt as the classic receipt reads it: the box, or a reverse
    // charge VIES confirmed, as the order was sold; the note names that charge.
    $vat_columns = pg_vat_order_columns($id);
    $row['vat_note'] = pg_vat_customer_billing(array('tax_exempt' => (string)$row['tax_exempt']) + $vat_columns, true)['note'];
    $row['tax_exempt'] = pg_sw_entity_order_tax_exempt($row['tax_exempt'], $vat_columns, true);

    $row['custom_field_1_label'] = '';
    $row['custom_field_2_label'] = '';
    if ((string)$row['custom_field_1'] !== '' || (string)$row['custom_field_2'] !== '') {
        $page_id = isset($_SESSION['ecommerce']['billing_information_page_id']) ? (int)$_SESSION['ecommerce']['billing_information_page_id'] : 0;
        $labels = ($page_id > 0)
            ? db_item("SELECT custom_field_1_label, custom_field_2_label FROM billing_information_pages WHERE page_id = '" . $page_id . "' LIMIT 1")
            : null;
        if (!is_array($labels)) {
            $labels = db_item(
                "SELECT billing_information_pages.custom_field_1_label, billing_information_pages.custom_field_2_label
                 FROM billing_information_pages
                 INNER JOIN page ON page.page_id = billing_information_pages.page_id
                 WHERE page.page_type = 'billing information'
                 ORDER BY billing_information_pages.page_id
                 LIMIT 1");
        }
        if (is_array($labels)) {
            $row['custom_field_1_label'] = (string)$labels['custom_field_1_label'];
            $row['custom_field_2_label'] = (string)$labels['custom_field_2_label'];
        }
    }

    return $row;
}

// Whether an order is tax-exempt, as the classic receipt reads it
// (pg_vat_customer_billing()): its box ticked where the store offers one
// ($exempt_offered), or a reverse charge of a VAT id VIES confirmed, unless
// every line was delivered in the seller's country. $vat_columns are
// pg_vat_order_columns()'s. '1' or ''. Pure.
function pg_sw_entity_order_tax_exempt($tax_exempt, $vat_columns, $exempt_offered)
{
    $billing = pg_vat_customer_billing(array('tax_exempt' => (string)$tax_exempt) + (array)$vat_columns, (bool)$exempt_offered);

    return $billing['tax_exempt'] ? '1' : '';
}

// $row (an order_items row) with the name and the date range of the event
// the line reserved, as the classic receipt prints them ('' each when it
// reserved none or calendars are off; a date no longer on the calendar says
// so), and its order's charged_currency
// and market_id (pg_order_kept_in()) for the line's amounts.
function pg_sw_entity_order_line_event($row)
{
    $order_id = isset($row['order_id']) ? (int)$row['order_id'] : 0;
    if ($order_id > 0 && function_exists('pg_order_kept_in')) {
        $row = pg_order_kept_in($order_id) + $row;
    }

    $row['event_name'] = '';
    $row['event_date'] = '';
    if (empty($row['calendar_event_id']) || !(defined('CALENDARS') && CALENDARS) || !function_exists('get_calendar_event')) return $row;

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/calendar_event_changed.php');
    $event = pg_calendar_event_order_line((int)$row['calendar_event_id'], (int)(isset($row['recurrence_number']) ? $row['recurrence_number'] : 0));
    if (is_array($event)) {
        $row['event_name'] = isset($event['name']) ? (string)$event['name'] : '';
        $row['event_date'] = isset($event['date_and_time_range']) ? trim(html_entity_decode(strip_tags((string)$event['date_and_time_range']), ENT_QUOTES, 'UTF-8')) : '';
    }

    return $row;
}

// The account $user_id's allow-listed columns, as pg_sw_entity_fields(
// 'account') reads them; null when there is no such account. One query
// (user and contact; tax columns came with an upgrade), one more for the
// country names (pg_geo_country_label_site()). Reward points only while
// the reward program runs, the affiliate code only while the affiliate
// program does; the time zone is the member's own, else the site's, by its
// pick-list label. The caller
// decides that the visitor may see this account.
function pg_sw_entity_account_read($user_id)
{
    $user_id = (int)$user_id;
    if ($user_id <= 0) return null;

    $tax = array();
    foreach (array('tax_number', 'tax_office') as $column) {
        $tax[] = pg_schema_has('contacts', $column) ? 'contacts.' . $column : 'NULL AS ' . $column;
    }

    $row = db_item(
        "SELECT user.user_reward_points, user.timezone,
                contacts.expiration_date, contacts.salutation, contacts.nickname,
                contacts.company, contacts.title, contacts.website,
                contacts.mobile_phone, contacts.business_phone, contacts.home_phone,
                contacts.business_city, contacts.business_country,
                contacts.affiliate_approved, contacts.affiliate_code,
                " . implode(', ', $tax) . "
         FROM user
         LEFT JOIN contacts ON contacts.id = user.user_contact
         WHERE user.user_id = '" . $user_id . "'
         LIMIT 1");
    if (!is_array($row)) return null;

    if (!(defined('ECOMMERCE_REWARD_PROGRAM') && ECOMMERCE_REWARD_PROGRAM)) $row['user_reward_points'] = null;
    if (!(defined('AFFILIATE_PROGRAM') && AFFILIATE_PROGRAM)) $row['affiliate_approved'] = 0;

    // The country in the page's language, as the classic my account page
    // names it.
    $row['business_country'] = pg_geo_country_label_site($row['business_country']);

    $zone = trim((string)$row['timezone']);
    if ($zone === '') $zone = (defined('TIMEZONE') && TIMEZONE != '') ? (string)TIMEZONE : (defined('SERVER_TIMEZONE') ? (string)SERVER_TIMEZONE : '');
    if ($zone !== '' && function_exists('get_timezones')) {
        $label = array_search(pg_timezone_list_value($zone), get_timezones());
        if ($label) $zone = (string)$label;
    }
    $row['timezone'] = $zone;

    return $row;
}

// The account values a widget tree binds, escaped for the token map; an
// empty array when the tree binds none (no query then) or there is no
// account.
function pg_sw_entity_account_tokens($user_id, $tree_json)
{
    if ((int)$user_id <= 0 || !pg_sw_entity_wanted('account', $tree_json)) return array();

    $row = pg_sw_entity_account_read($user_id);
    if (!is_array($row)) return array();

    return array_map('h', pg_sw_entity_values('account', $row, array('date_format' => pg_sw_default_date_format('date'))));
}

// Whether a widget tree binds any allow-listed value of $entity, read from
// its JSON (a condition or an attribute counts too).
function pg_sw_entity_wanted($entity, $tree_json)
{
    foreach (array_keys(pg_sw_entity_fields($entity)) as $token) {
        if (strpos((string)$tree_json, $token) !== false) return true;
    }

    return false;
}
