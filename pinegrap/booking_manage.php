<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A booking's manage page, opened from the signed link of its mails
 * (?b=<id>&t=<token>) without an account, and from the bookings section of
 * the my_account widget: the booking, its .ics file (&ics=1), and, while
 * the policy allows it, cancel and a move to another free time of the same
 * service and staff member (&m=<month>&d=<day> pick the time). Opening the
 * link changes nothing; only a POST with the form token does
 * (includes/fn/booking_manage.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

include('init.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/mail_link_landing.php');
pg_widget_load('booking');

// A personal answer: never kept by a cache, never indexed, and the signed
// address is not handed to another site as a referrer.
header('Cache-Control: no-store, private');
header('X-Robots-Tag: noindex, nofollow');
header('Referrer-Policy: no-referrer');

$bm_post = (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) === 'POST');
$bm_throttled = pg_booking_throttled($bm_post ? 'hold' : 'read');

if ($bm_throttled) {
    header('Retry-After: ' . $bm_throttled);
    output_error(h(lang('Too many requests from your address. Please wait a moment and try again.')), 429);
}

if ($bm_post) {
    validate_token_field();
}

$bm_input = $bm_post ? $_POST : $_GET;
$bm_now = time();
$bm_row = pg_booking_ready() ? pg_booking_manage_find($bm_input['b'] ?? '', $bm_input['t'] ?? '', $bm_now) : null;
$bm_title = lang('Your booking');

if ($bm_row === null) {
    $bm_refusal = (pg_booking_ready() && pg_booking_manage_ended($bm_input['b'] ?? '', $bm_input['t'] ?? '', $bm_now))
        ? lang('The time of this booking has passed, so it can no longer be viewed or changed here.')
        : lang('This link cannot be used. It may be incomplete, or a newer e-mail about the booking carries its link.');

    set_response_code(404);
    print output_header_secure(array('title' => $bm_title))
        . pg_secure_card('bi-calendar-x', $bm_title, '<p>' . h($bm_refusal) . '</p>' . (pg_booking_ready() ? pg_booking_contact_html(pg_booking_contact()) : pg_mail_link_way_on_html()))
        . output_footer_secure();
    exit;
}

$bm_id = (int) $bm_row['id'];
$bm_token = (string) $bm_input['t'];
$bm_page = OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/booking_manage.php';
$bm_link = $bm_page . '?b=' . $bm_id . '&t=' . $bm_token;
$bm_context = pg_booking_message_context($bm_row) + array(
    'host'  => pg_booking_uid_host($bm_id),
    'store' => defined('ORGANIZATION_NAME') ? (string) ORGANIZATION_NAME : '',
);

if (!$bm_post && !empty($_GET['ics'])) {
    header('Content-Type: text/calendar; charset=utf-8');
    header('Content-Disposition: attachment; filename="booking-' . $bm_id . '.ics"');
    print pg_booking_ics($bm_row, $bm_context + array('person' => pg_booking_message_person($bm_row)), $bm_now);
    exit;
}

$bm_policy = pg_booking_widget_policy();
$bm_rights = pg_booking_manage_rights($bm_row, $bm_policy, $bm_now);
$bm_engine = $bm_rights['reschedule'] ? pg_booking_manage_engine($bm_row) : null;
$bm_closed = pg_booking_change_closed($bm_row, $bm_policy, $bm_now);
$bm_closed_text = lang('This booking can no longer be changed online. To change or cancel it, get in touch with us.');
$bm_error = '';

if ($bm_post) {
    $bm_action = is_string($_POST['action'] ?? null) ? $_POST['action'] : '';

    if (isset($_POST['at']) && ((string) (is_scalar($_POST['at']) ? $_POST['at'] : '') !== (string) (int) $bm_row['start_at'])) {

        // The link outlives a move: a page opened before one shows the time
        // the booking had, so what it posts is not meant for the new one.
        $bm_error = lang('The booking was changed meanwhile. Please check it and try again.');

    } elseif (($bm_action === 'cancel') && $bm_rights['refund']) {

        // The deposit awaits a refund: the staff end the request, not the
        // customer, so the owed refund stays on the agenda.
        $bm_error = pg_booking_manage_refund_text();

    } elseif (($bm_action === 'cancel') && $bm_rights['cancel']) {

        if (pg_booking_manage_cancel($bm_row, $bm_now)) {
            go($bm_link . '&done=cancelled');
        }

        $bm_error = lang('The booking was changed meanwhile. Please check it and try again.');

    } elseif (($bm_action === 'move') && ($bm_engine !== null)) {

        $bm_start = (is_scalar($_POST['start'] ?? null) && preg_match('/^\d{1,10}$/', (string) $_POST['start'])) ? (int) $_POST['start'] : 0;
        $bm_day = ($bm_start > 0) ? (new DateTime('@' . $bm_start))->setTimezone(new DateTimeZone($bm_policy['zone']))->format('Y-m-d') : '';
        $bm_moved = (($bm_start > 0) && in_array($bm_start, pg_booking_manage_times($bm_row, $bm_engine, $bm_day, $bm_now), true))
            ? pg_booking_manage_move($bm_row, $bm_engine[0], $bm_start, $bm_now)
            : 'taken';

        if ($bm_moved === 'ok') {
            go($bm_link . '&done=moved');
        }

        $bm_error = ($bm_moved === 'taken') ? pg_booking_widget_taken_text()
            : lang('The booking was changed meanwhile. Please check it and try again.');

    } else {
        $bm_error = $bm_closed ? $bm_closed_text : lang('The booking was changed meanwhile. Please check it and try again.');
    }
}

// A deposit already paid is not given back by a cancel: said before the
// customer cancels and once they have.
$bm_paid_deposit = (pg_booking_deposit_view($bm_row)['state'] === 'paid')
    ? '<p class="mb-5">' . h(lang('The deposit you paid is not refunded automatically. Please contact us about it.')) . '</p>' : '';

// What becomes of an order not paid yet, said in the same two places.
$bm_order = null;
$bm_order_ended = pg_booking_cancel_order_ended($bm_row);

if (pg_booking_deposit_view($bm_row)['state'] === 'unpaid') {
    $bm_order = pg_booking_cancel_order_read($bm_row);
}

$bm_order_line = pg_booking_cancel_order_customer_text($bm_order, $bm_order_ended, (string) $bm_row['status'] === 'cancelled');
$bm_order_text = ($bm_order_line !== '') ? '<p class="mb-5">' . h($bm_order_line) . '</p>' : '';

// The booking.
$bm_times = pg_booking_message_times((int) $bm_row['start_at'], (int) $bm_row['end_at'], $bm_context['zone'], $bm_context['date_code'], $bm_context['time_code']);
$bm_status = (string) $bm_row['status'];
$bm_content = '';
// The day of the mail's subject has its month as a word: the shop reads it, and
// its order of day and month may not be the customer's.
$bm_reach = pg_booking_contact_html($bm_context['contact'], pg_tr_data_text((string) $bm_row['service_name']), _pg_sw_long_date((int) $bm_row['start_at']));

// How to reach the business follows whatever is to be asked about.
$bm_order_stays = ($bm_order !== null) && (($bm_order['kind'] !== 'goes') || ($bm_status === 'cancelled'));
$bm_money = $bm_paid_deposit . $bm_order_text . ((($bm_paid_deposit !== '') || $bm_order_stays) ? $bm_reach : '');

$bm_done = is_string($_GET['done'] ?? null) ? $_GET['done'] : '';

if (!$bm_post && ($bm_done === 'cancelled') && ($bm_status === 'cancelled')) {
    $bm_content .= '<div class="alert theme-success" role="status">' . h(pg_booking_manage_cancelled_text(pg_booking_message_mailed($bm_id, 'cancelled', (int) $bm_row['updated_at']))) . '</div>' . $bm_money;
} elseif (!$bm_post && ($bm_done === 'moved')) {
    $bm_content .= '<div class="alert theme-success" role="status">' . h(pg_booking_manage_moved_text(pg_booking_message_mailed($bm_id, 'rescheduled', (int) $bm_row['updated_at']))) . '</div>';
}

if ($bm_error !== '') {
    $bm_content .= '<div class="alert theme-danger" role="alert">' . h($bm_error) . '</div>';
}

$bm_facts = array(
    (lang(array('string' => 'Service (booked)', 'if_known' => true)) ?? lang('Service')) => pg_booking_service_for(pg_tr_data_text((string) $bm_row['service_name']), pg_booking_message_person($bm_row)),
    lang('Staff member') => (string) $bm_row['staff_name'],
    lang('Room or device') => pg_booking_resources_told($bm_row),
    lang('Date')    => lang((new DateTime('@' . (int) $bm_row['start_at']))->setTimezone(new DateTimeZone($bm_policy['zone']))->format('l')) . ' ' . $bm_times['date'],
    lang('Time')    => $bm_times['time'],
    lang('Time zone') => $bm_times['zone'],
    lang('Place')   => (string) $bm_context['place'],
    lang('Status')  => pg_booking_customer_status_label($bm_status),
    (lang(array('string' => 'Deposit (of a booking)', 'if_known' => true)) ?? lang('Deposit')) => pg_booking_deposit_words(pg_booking_deposit_view($bm_row)),
);

$bm_content .= '<dl class="mb-12">';

foreach ($bm_facts as $bm_label => $bm_value) {
    if ($bm_value !== '') {
        $bm_content .= '<dt class="small fg-secondary">' . h($bm_label) . '</dt><dd class="mb-5' . (($bm_label === lang('Room or device')) ? ' text-break' : '') . '">' . h($bm_value) . '</dd>';
    }
}

$bm_content .= pg_booking_link_meeting_url_row($bm_context['meeting_url']) . '</dl>';

if ($bm_status !== 'cancelled') {
    $bm_content .= '<p class="mb-12 pg-print-none"><a class="btn btn-outline theme-secondary" href="' . h($bm_link . '&ics=1') . '">'
        . '<i class="bi bi-calendar-plus me-3" aria-hidden="true"></i>' . h(lang('Add to calendar')) . '</a></p>';
}

$bm_hidden = get_token_field()
    . '<input type="hidden" name="b" value="' . $bm_id . '">'
    . '<input type="hidden" name="at" value="' . (int) $bm_row['start_at'] . '">'
    . '<input type="hidden" name="t" value="' . h($bm_token) . '">';

// A move: the free days of a month, then the times of the chosen day.
if ($bm_engine !== null) {
    $bm_months = pg_booking_manage_months($bm_now, (int) $bm_policy['horizon_days'], $bm_policy['zone']);
    $bm_month = pg_booking_manage_month($_GET['m'] ?? null, $bm_months, (int) $bm_row['start_at'], $bm_policy['zone']);
    $bm_index = array_search($bm_month, $bm_months, true);
    $bm_days = pg_booking_manage_days($bm_row, $bm_engine, $bm_month, $bm_now);
    $bm_day = (is_string($_GET['d'] ?? null) && in_array($_GET['d'], $bm_days, true)) ? $_GET['d'] : '';
    $bm_zone = new DateTimeZone($bm_policy['zone']);

    $bm_content .= '<section class="pg-print-none"><h2 class="h6 mb-5">' . h(lang('Move to another time')) . '</h2>'
        . '<div class="d-flex align-items-center justify-content-between mb-5">';
    $bm_content .= ($bm_index > 0)
        ? '<a class="btn btn-sm btn-outline theme-secondary" href="' . h($bm_link . '&m=' . $bm_months[$bm_index - 1]) . '" aria-label="' . h(lang('Previous month')) . '"><i class="bi bi-chevron-left" aria-hidden="true"></i></a>'
        : '<span></span>';
    $bm_content .= '<span class="fw-semibold">' . h(pg_widget_month_name((int) substr($bm_month, 5, 2)) . ' ' . substr($bm_month, 0, 4)) . '</span>';
    $bm_content .= ($bm_index < count($bm_months) - 1)
        ? '<a class="btn btn-sm btn-outline theme-secondary" href="' . h($bm_link . '&m=' . $bm_months[$bm_index + 1]) . '" aria-label="' . h(lang('Next month')) . '"><i class="bi bi-chevron-right" aria-hidden="true"></i></a>'
        : '<span></span>';
    $bm_content .= '</div>';

    if (!$bm_days) {
        $bm_content .= '<p class="fg-secondary mb-12">' . h(lang('No free times this month.')) . '</p>';
    } else {
        $bm_content .= '<div class="d-flex flex-wrap gap-3 mb-12">';

        foreach ($bm_days as $bm_free_day) {
            $bm_free = new DateTime($bm_free_day . ' 12:00:00', $bm_zone);
            $bm_label = lang($bm_free->format('D')) . ' ' . $bm_free->format($bm_context['date_code']);
            $bm_content .= '<a class="btn btn-sm ' . (($bm_free_day === $bm_day) ? 'btn-solid theme-primary' : 'btn-outline theme-secondary') . '"'
                . ' href="' . h($bm_link . '&m=' . $bm_month . '&d=' . $bm_free_day) . '"'
                . (($bm_free_day === $bm_day) ? ' aria-current="date"' : '') . '>' . h($bm_label) . '</a>';
        }

        $bm_content .= '</div>';
    }

    if ($bm_day !== '') {
        $bm_starts = pg_booking_manage_times($bm_row, $bm_engine, $bm_day, $bm_now);
        $bm_content .= '<form method="post" action="' . h($bm_page) . '" class="mb-12">' . $bm_hidden
            . '<input type="hidden" name="action" value="move">'
            . '<p class="mb-5">' . h(lang('Choose the new time:')) . ' ' . h(str_replace('{zone}', $bm_times['zone'], lang('Times are in {zone}.'))) . '</p><div class="d-flex flex-wrap gap-3">';

        foreach (pg_booking_time_labels($bm_starts, $bm_policy['zone']) as $bm_start => $bm_start_label) {
            $bm_content .= '<button type="submit" name="start" value="' . (int) $bm_start . '" class="btn btn-sm btn-outline theme-primary">'
                . h($bm_start_label) . '</button>';
        }

        $bm_content .= '</div></form>';
    }

    $bm_content .= '</section>';
}

if ($bm_rights['cancel']) {
    // Asked twice without a script: the button that cancels shows only once
    // the customer opened this.
    $bm_content .= '<details class="pg-print-none"><summary class="btn btn-outline theme-danger">' . h(lang('Cancel booking')) . '</summary>'
        . '<form method="post" action="' . h($bm_page) . '" class="mt-5">' . $bm_hidden
        . '<input type="hidden" name="action" value="cancel">'
        . '<p class="mb-5">' . h(lang('The time will be given to someone else.')) . '</p>' . $bm_money
        . '<button type="submit" class="btn btn-solid theme-danger">' . h(lang('Yes, cancel')) . '</button>'
        . '</form></details>';
} elseif ($bm_rights['refund']) {
    // In the cancel button's place; a refused cancel already says it above.
    $bm_content .= ($bm_error !== pg_booking_manage_refund_text())
        ? '<p class="fg-secondary">' . h(pg_booking_manage_refund_text()) . '</p>' : '';
} elseif ($bm_closed) {
    // A refused cancel or move already says it above.
    $bm_content .= (($bm_error !== $bm_closed_text) ? '<p>' . h($bm_closed_text) . '</p>' : '') . $bm_reach;
}

print output_header_secure(array('title' => $bm_title))
    . pg_secure_card('bi-calendar-check', $bm_title, $bm_content)
    . output_footer_secure();
