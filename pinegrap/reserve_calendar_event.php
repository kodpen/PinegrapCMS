<?php
/**
 * PineGrap - Enterprise Website Platform
 *
 * Originally developed as LiveSite by Camelback Web Architects.
 * Since 2017, maintained and evolved by Erdal Güral (Kodpen) under the name PineGrap.
 * The final LiveSite update (2019) has been integrated into PineGrap.
 * LiveSite remains available as a separate downloadable legacy version.
 *
 * @author      Camelback Web Architects
 *              Erdal Güral (Kodpen)
 * @link        https://livesite.com
 *              https://kodpen.com
 * @copyright   2001–2019 Camelback Consulting, Inc.
 *              2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

include('init.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/page_answer.php');

// Sent from a kept page before the form had its token: the page is drawn
// afresh with what was typed.
require_once(PG_FUNCTIONS_DIR . '/includes/fn/page_cache_event.php');

$again = pg_page_cache_event_again($_POST);

if ($again !== '') {
    header('Location: ' . $again);
    exit();
}

validate_token_field();

require_cookies();

// Each of these fields holds one value. One posted as a list counts as not
// given: calendar_event_id[] became the form's session key and stopped the
// request with a TypeError, page_id[] logged "Array to string conversion".
pg_request_single_values(array('calendar_event_id', 'page_id', 'recurrence_number', 'waiting_list', 'email_address', 'waiting_kind'));

include_once('liveform.class.php');
$liveform = new liveform('reserve_calendar_event', $_POST['calendar_event_id'] ?? 0);
$liveform->add_fields_to_session();

// With the calendars switched off the cart checks no reservation and a
// completed order takes no place, so a Reserve form posted from a page opened
// before is refused.
if (!defined('CALENDARS') || (CALENDARS != true)) {
    log_activity(pg_log_lang(array('string' => 'access denied to reserve calendar event because calendars are disabled')), $_SESSION['sessionusername'] ?? '');
    output_error(lang('Reservations are not allowed for this calendar event.') . ' <a href="javascript:history.go(-1);">' . lang('Go back') . '</a>.');
}

// get values from form
$send_to = $liveform->get_field_value('send_to');
$page_id = $liveform->get_field_value('page_id');
$calendar_event_id = $liveform->get_field_value('calendar_event_id');
$recurrence_number = $liveform->get_field_value('recurrence_number');

// get page properties
$query =
    "SELECT
        page_name,
        page_folder as folder_id,
        page_type
    FROM page
    WHERE page_id = ?";
$result = db_q($query, array((string) $page_id)) or output_error('Query failed.');

$row = mysqli_fetch_assoc($result);

// A page the visitor may not open is answered as one that does not exist. One
// that opens to whoever signs in, or goes on as a guest, is asked for below.
if (!$row || (pg_page_for_visitor($page_id, '', true) === null)) {
    if ($row) {
        log_activity(pg_log_lang(array('string' => 'access denied to reserve calendar event ({var:1}) for page ({var:2}) because visitor does not have view access to page', 'vars' => array('#' . (int) $calendar_event_id, $row['page_name']))), $_SESSION['sessionusername'] ?? '');
    } else {
        log_activity(pg_log_lang(array('string' => 'access denied to reserve calendar event because page does not exist')), $_SESSION['sessionusername'] ?? '');
    }

    pg_page_not_found();
}

$page_name = $row['page_name'];
$folder_id = $row['folder_id'];
$page_type = $row['page_type'];

// A page built in the visual editor reserves through the calendar event
// widget it carries: the widget's calendars answer for the page type and for
// calendar_event_views_calendars_xref, which only the legacy page type has.
$widget_page = ($page_type != 'calendar event view')
    && function_exists('pg_sw_calendar_event_page_allows')
    && pg_sw_calendar_event_page_allows($page_id, $calendar_event_id);

// if the page type is not calendar event view, then log activity and output error
if (($page_type != 'calendar event view') && !$widget_page) {
    log_activity(pg_log_lang(array('string' => 'access denied to reserve calendar event for page ({var:1}) because page is not a calendar event view', 'vars' => $page_name)), $_SESSION['sessionusername'] ?? '');
    pg_page_not_found();
}

// An event that does not exist (or none given) stops at the check below, as
// an unpublished one does.
$calendar_event = get_calendar_event($calendar_event_id, $recurrence_number) ?: array('published' => 0, 'name' => '');

// if the calendar event is not published, then log activity and output error
if ($calendar_event['published'] == 0) {
    log_activity(pg_log_lang(array('string' => 'access denied to reserve calendar event ({var:1}) for page ({var:2}) because calendar event is not published.', 'vars' => array($calendar_event['name'], $page_name))), $_SESSION['sessionusername'] ?? '');
    output_error(lang('You do not have access to reserve this calendar event because it is not published.') . ' <a href="javascript:history.go(-1);">' . lang('Go back') . '</a>.');
}

// get all calendars that belong to this event
$query = "SELECT calendar_id FROM calendar_events_calendars_xref WHERE calendar_event_id = ?";
$result = db_q($query, array((string) $calendar_event_id)) or output_error('Query failed.');

$calendar_ids = array();

// loop through calendars in order to add them to array
while ($row = mysqli_fetch_assoc($result)) {
    $calendar_ids[] = $row['calendar_id'];
}

$calendar_condition = pg_calendar_event_view_calendar_condition($calendar_ids);

// check if this calendar event is in a calendar that is allowed to appear on this page
// (a widget page was already checked against the widget's calendars above;
// an event in no calendar is allowed on no calendar event view page)
$allowed_in_view = $widget_page;

if (!$widget_page && ($calendar_condition !== null)) {
    $query =
        "SELECT calendar_id
        FROM calendar_event_views_calendars_xref
        WHERE
            " . $calendar_condition[0] . "
            AND (page_id = ?)";
    $result = db_q($query, array_merge($calendar_condition[1], array((string) $page_id))) or output_error('Query failed.');
    $allowed_in_view = (mysqli_num_rows($result) > 0);
}

// if calendar event is not allowed in this view, then log activity and output error
if (!$allowed_in_view) {
    log_activity(pg_log_lang(array('string' => 'access denied to reserve calendar event ({var:1}) for page ({var:2}) because calendar event is not allowed in this calendar event view.', 'vars' => array($calendar_event['name'], $page_name))), $_SESSION['sessionusername'] ?? '');
    output_error(lang('You do not have access to reserve this calendar event because it is not allowed in this calendar event view.') . ' <a href="javascript:history.go(-1);">' . lang('Go back') . '</a>.');
}

// if reservations is disabled for this calendar event, then log activity and output error
if ($calendar_event['reservations'] == 0) {
    log_activity(pg_log_lang(array('string' => 'access denied to reserve calendar event ({var:1}) for page ({var:2}) because reservations are not enabled for this calendar event.', 'vars' => array($calendar_event['name'], $page_name))), $_SESSION['sessionusername'] ?? '');
    output_error(lang('Reservations are not allowed for this calendar event.') . ' <a href="javascript:history.go(-1);">' . lang('Go back') . '</a>.');
}

// The reservation is sold as the event's product, so with the shop switched
// off it is refused, and the waiting list for it as well.
if (((string) $calendar_event['product_id'] !== '') && pg_shop_off()) {
    log_activity(pg_log_lang(array('string' => 'access denied to reserve calendar event ({var:1}) for page ({var:2}) because the shop is disabled.', 'vars' => array($calendar_event['name'], $page_name))), $_SESSION['sessionusername'] ?? '');
    pg_shop_off_refuse();
}

// if the product no longer exists for the calendar event, then log activity and output error
if ($calendar_event['product_id'] == '') {
    log_activity(pg_log_lang(array('string' => 'access denied to reserve calendar event ({var:1}) for page ({var:2}) because product no longer exists for calendar event.', 'vars' => array($calendar_event['name'], $page_name))), $_SESSION['sessionusername'] ?? '');
    output_error(lang('You do not have access to reserve this calendar event because the product for it no longer exists.') . ' <a href="javascript:history.go(-1);">' . lang('Go back') . '</a>.');
}

// A switched-off product hides the Reserve button; a page opened before it
// was switched off goes back with the cart's message, not on to the next page
// with nothing added.
if ($calendar_event['product_enabled'] != 1) {
    log_activity(pg_log_lang(array('string' => 'access denied to reserve calendar event ({var:1}) for page ({var:2}) because the product for it is disabled.', 'vars' => array($calendar_event['name'], $page_name))), $_SESSION['sessionusername'] ?? '');
    $liveform->mark_error('', lang('Sorry, that product could not be added. The product might no longer exist or might have recently been disabled.'));
    header('Location: ' . URL_SCHEME . HOSTNAME . pg_safe_redirect_path($liveform->get_field_value('send_to')));
    exit();
}

// A recurring event takes only an occurrence it has that was not removed
// from the calendar: the posted number dates the "event has ended" check
// below, with shared spots as with separate ones.
$calendar_event_exceptions = array();
$result = db_q("SELECT recurrence_number FROM calendar_event_exceptions WHERE calendar_event_id = ?", array((string) $calendar_event_id)) or output_error('Query failed.');

while ($row = mysqli_fetch_assoc($result)) {
    $calendar_event_exceptions[] = $row['recurrence_number'];
}

if (!pg_calendar_reserve_occurrence_ok($recurrence_number, $calendar_event['recurrence'], $calendar_event['total_recurrence_number'], $calendar_event['separate_reservations'], $calendar_event_exceptions)) {
    log_activity(pg_log_lang(array('string' => 'access denied to reserve calendar event ({var:1}) for page ({var:2}) because the occurrence does not take place.', 'vars' => array($calendar_event['name'], $page_name))), $_SESSION['sessionusername'] ?? '');
    output_error(lang('Sorry, you may not reserve this event because this date does not take place.') . ' <a href="javascript:history.go(-1);">' . lang('Go back') . '</a>.');
}

// if the event is in the past, then log activity and output error
if (strtotime($calendar_event['end_date_and_time']) < time()) {
    log_activity(pg_log_lang(array('string' => 'access denied to reserve calendar event ({var:1}) for page ({var:2}) because the calendar event has ended.', 'vars' => array($calendar_event['name'], $page_name))), $_SESSION['sessionusername'] ?? '');
    output_error(lang('Sorry, you may not reserve this event because the event has ended.') . ' <a href="javascript:history.go(-1);">' . lang('Go back') . '</a>.');
}

// if user does not have access to calendar event view page, log and output error
if (pg_page_view_access($page_id, $folder_id) == false) {
    log_activity(pg_log_lang(array('string' => 'access denied to reserve calendar event ({var:1}) for page ({var:2}) because visitor does not have view access to page', 'vars' => array($calendar_event['name'], $page_name))), $_SESSION['sessionusername'] ?? '');
    output_error(lang('You do not have access to reserve this calendar event.') . ' <a href="javascript:history.go(-1);">' . lang('Go back') . '</a>.');
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/event_ticket_kinds.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/event_ticket_form.php');

// The sale of the date closed before its start: neither a reservation nor a
// waiting list request is taken.
if (!empty($calendar_event['sale_closed'])) {
    $liveform->mark_error('', h(pg_event_sale_closed_text()));
    header('Location: ' . URL_SCHEME . HOSTNAME . pg_safe_redirect_path($liveform->get_field_value('send_to')));
    exit();
}

// The waiting list of a full date ("Tell me when a place frees"): the
// address is kept as a back-in-stock request is, and the visitor goes back
// to the page with the answer. Nothing is added to the cart.
if ((string) $liveform->get_field_value('waiting_list') === '1') {
    $waiting_status = pg_stock_notify_throttled()
        ? 'throttled'
        : pg_stock_notify_event_request($calendar_event_id, $recurrence_number, (string) $liveform->get_field_value('email_address'), (defined('USER_LOGGED_IN') && USER_LOGGED_IN && defined('USER_ID')) ? (int) USER_ID : 0, (int) $liveform->get_field_value('waiting_kind'));

    $waiting_message = ($waiting_status === 'throttled')
        ? lang('Too many requests from your address. Please wait a moment and try again.')
        : pg_stock_notify_event_status_message($waiting_status);

    if (pg_stock_notify_status_ok($waiting_status)) {
        // The sentence carries "Stop waiting"; the date's waiting line prints
        // the hidden form it posts (pg_stock_notify_event_line()).
        pg_stock_notify_withdraw_offer('event', $calendar_event_id, $recurrence_number, (string) $liveform->get_field_value('email_address'));
        $liveform->add_notice(h($waiting_message) . ' ' . pg_stock_notify_withdraw_button_html());
    } else {
        $liveform->mark_error('email_address', h($waiting_message));
    }

    header('Location: ' . URL_SCHEME . HOSTNAME . pg_safe_redirect_path($liveform->get_field_value('send_to')));
    exit();
}

// if no spot is left for a ticket of this calendar event (pg_event_date_full()),
// or if inventory is enabled for product and the inventory quantity is 0 and this product is not allowed to be backordered
// then add error and forward visitor back to previous screen
if (
    pg_event_date_full($calendar_event)
    ||
    (
        ($calendar_event['inventory'] == 1)
        && ($calendar_event['inventory_quantity'] == 0)
        && ($calendar_event['backorder'] == 0)
    )
) {
    $liveform->mark_error('', lang('Sorry, there are no remaining spots.'));
    header('Location: ' . URL_SCHEME . HOSTNAME . pg_safe_redirect_path($liveform->get_field_value('send_to')));
    exit();
}

// Nothing is sold while the shop's prices are carried over to another base currency.
if (pg_base_move_sale_refuse($liveform)) {
    header('Location: ' . URL_SCHEME . HOSTNAME . pg_safe_redirect_path($liveform->get_field_value('send_to')));
    exit();
}

// An event with several kinds of ticket: the kinds asked for go into the cart
// together, a line each, or none of them does.
if (pg_event_ticket_form_on($calendar_event_id)) {
    $tickets_problem = pg_event_ticket_form_add($calendar_event, $recurrence_number, $liveform->get_field_value('ticket_quantity'));

    if ($tickets_problem !== '') {
        $liveform->mark_error('', h($tickets_problem));
        header('Location: ' . URL_SCHEME . HOSTNAME . pg_safe_redirect_path($liveform->get_field_value('send_to')));
        exit();
    }

    update_order_item_prices();
    apply_offers_to_cart();

    header('Location: ' . URL_SCHEME . HOSTNAME . pg_cart_next_page_path($calendar_event['next_page_id']));

    $liveform->remove_form();
    exit();
}

// we have checked for all errors, so now we may proceed with adding order item to order
initialize_order();

// The line takes the occurrence its places are counted on, as
// get_calendar_event() reads them: the posted one for a repeating event with
// separate places, else 0. An event that no longer repeats but keeps an old
// repeat count kept the posted number, so the completed order took the
// places off a row nobody reads and the event never filled up.
$recurrence_number = pg_stock_notify_event_date($calendar_event, $recurrence_number);

// add order item to order
$order_item_id = add_order_item($calendar_event['product_id'], 1, 0, '', '', $calendar_event_id, $recurrence_number);

// A refused line (the product switched off meanwhile) goes back with the
// cart's message instead of on to the next page as if it were added.
if ($order_item_id === false) {
    $liveform->mark_error('', lang('Sorry, that product could not be added. The product might no longer exist or might have recently been disabled.'));
    header('Location: ' . URL_SCHEME . HOSTNAME . pg_safe_redirect_path($liveform->get_field_value('send_to')));
    exit();
}

// An item has been added to the order, so offers for this order
// need to be refreshed, so that the subtotal in a cart region is accurate.
update_order_item_prices();
apply_offers_to_cart();

// send user to next page
header('Location: ' . URL_SCHEME . HOSTNAME . pg_cart_next_page_path($calendar_event['next_page_id']));

$liveform->remove_form();
?>