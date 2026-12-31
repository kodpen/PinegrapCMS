<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Ticket check-in at the door. The page is drawn once, built for a phone;
 * every action after that (a scan, a typed code, a name search, a check-in
 * from the search, an undo) is a POST to this same file that answers in
 * JSON. The camera is read through the scanner (assets/js/pg_qr_scan.js);
 * without a camera the typed code is the way.
 * The work itself is in includes/fn/event_check_in.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

include('init.php');

require_once(PG_FUNCTIONS_DIR . '/includes/fn/event_check_in.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/event_check_in_member.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/event_ticket_move_html.php');

$request = (isset($_POST['request']) && is_string($_POST['request'])) ? $_POST['request'] : '';

/**
 * Sends one JSON answer and stops.
 *
 * @param array $data
 * @param int   $status
 */
function event_check_in_json(array $data, $status = 200)
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: private, no-store');
    header('X-Robots-Tag: noindex');
    echo json_encode($data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE);
    exit();
}

// A script waiting for JSON gets its refusal in JSON, not the login page.
if (($request !== '') && !USER_LOGGED_IN) {
    event_check_in_json(array('ok' => false, 'code' => 'session', 'message' => lang('You are signed out. What you typed stays on this page: sign in again in a new tab, come back here and try again.')), 401);
}

$user = validate_user();
$event_access = 'validate_calendar_event_access';

// No right of its own: an event's tickets for whoever may manage a calendar,
// a product's for whoever manages commerce.
$may_enter = ((int) $user['role'] < 3)
    || !empty($user['manage_ecommerce'])
    || (!empty($user['manage_calendars']) && validate_calendars_access($user, true));

if (!$may_enter) {
    log_activity(lang('access denied to ticket check-in'), $_SESSION['sessionusername'] ?? '');

    if ($request !== '') {
        event_check_in_json(array('ok' => false, 'code' => 'denied', 'message' => lang('Access denied.')), 403);
    }

    output_error(lang('Access denied') . '. <a href="javascript:history.go(-1)">' . lang('Go back') . '</a>.');
}

if ($request !== '') {
    $post_token = (isset($_POST['token']) && is_string($_POST['token'])) ? $_POST['token'] : '';
    $session_token = (string) ($_SESSION['software']['token'] ?? '');

    if (($session_token === '') || !hash_equals($session_token, $post_token)) {
        event_check_in_json(array('ok' => false, 'code' => 'token', 'message' => lang('Your session expired. Reload the page and try again.')), 403);
    }

    if (!pg_event_tickets_ready()) {
        event_check_in_json(array('ok' => false, 'code' => 'off', 'message' => lang('Tickets are not set up on this site.')), 409);
    }

    $pick = pg_check_in_pick_parse($_POST['pick'] ?? null);

    if (($pick === null) || !pg_check_in_pick_allowed($pick, $user, $event_access)) {
        event_check_in_json(array('ok' => false, 'code' => 'pick', 'message' => lang('Choose an event or a ticket product first.')), 400);
    }

    $pick = pg_check_in_pick_with_day($pick, $user);

    // A page left open past midnight works on its day while one of the day's
    // entries still runs; after that it is told of the new day.
    if (($pick['kind'] === 'day') && !pg_check_in_day_open($pick, time())) {
        $new_day = pg_check_in_day_pick(date('Y-m-d'), $user);

        event_check_in_json(array(
            'ok'      => false,
            'code'    => 'day',
            'message' => ($new_day !== null)
                ? lang('The day has changed: this page still shows the entries of an earlier day.')
                : lang('The day has changed, and no entry begins today. Choose an event date.'),
            'day'     => $new_day,
        ), 409);
    }

    $ticket_id = (isset($_POST['ticket_id']) && is_string($_POST['ticket_id']) && ctype_digit($_POST['ticket_id'])) ? (int) $_POST['ticket_id'] : 0;
    // A telephone left open keeps yesterday's date of a series: today's
    // guests would be refused as "Already checked in" there.
    $pick_event = ($pick['kind'] === 'event') ? get_calendar_event((int) $pick['event_id'], (int) $pick['recurrence_number']) : null;
    $ended = (is_array($pick_event) && pg_check_in_date_ended($pick_event, time()))
        ? lang('This date has ended: choose the one that runs now.') : '';
    $closed = pg_check_in_pick_closed($pick);

    if ($closed) {
        $ended = lang('This date was taken off the calendar: nobody can be checked in.');
    }

    if (($pick['kind'] === 'day') && ($pick['day'] !== date('Y-m-d'))) {
        $ended = lang('These are the entries of an earlier day: the last of them still run.');
    }

    $counts_out = function () use ($pick, $ended, $user) {
        $counts = ($pick['kind'] === 'day') ? pg_check_in_day_counts($pick, $user, time()) : pg_check_in_counts($pick);

        // While an earlier day still runs its page offers the new one too.
        if (($pick['kind'] === 'day') && ($ended !== '')) {
            $counts['day'] = pg_check_in_day_pick(date('Y-m-d'), $user);
            $counts['day_text'] = $ended;
        }

        return $counts + array('text' => pg_check_in_detail_join(array(
            lang(array('string' => '{var:1} of {var:2} checked in', 'vars' => array($counts['checked_in'], $counts['sold']))), $ended)));
    };

    if ($request === 'counts') {
        event_check_in_json(array('ok' => true, 'counts' => $counts_out()));
    }

    if ($request === 'list') {
        $show = pg_check_in_list_show($_POST['show'] ?? null);
        $q = (isset($_POST['q']) && is_string($_POST['q'])) ? trim($_POST['q']) : '';
        $after_id = (isset($_POST['after']) && is_string($_POST['after']) && ctype_digit($_POST['after'])) ? (int) $_POST['after'] : 0;
        $list = pg_check_in_list($pick, array('show' => $show, 'q' => $q, 'after_id' => $after_id));
        $last = end($list['tickets']);

        event_check_in_json(array(
            'ok'     => true,
            'rows'   => array_map('pg_check_in_row_out', $list['tickets']),
            'more'   => $list['more'],
            'next'   => is_array($last) ? (int) $last['id'] : 0,
            'closed' => $closed,
            'empty'  => pg_check_in_list_empty_text($show, $q),
            'notes'  => ($after_id === 0) ? pg_check_in_list_notes($pick) : array(),
            'member' => ($after_id === 0) ? pg_check_in_member_asked($q, date('Y-m-d'), (int) $user['id'], time()) : null,
        ));
    }

    if (($request === 'scan') || ($request === 'check_in')) {
        if ($closed) {
            event_check_in_json(array('ok' => false, 'code' => 'closed', 'message' => $ended), 409);
        }

        if ($request === 'scan') {
            $hash = pg_event_ticket_code_hash((isset($_POST['code']) && is_string($_POST['code'])) ? $_POST['code'] : '');
            $find = function () use ($hash, $pick) {
                return pg_check_in_ticket_find('code_hash', $hash, $pick);
            };
        } else {
            $find = function () use ($ticket_id, $pick) {
                return pg_check_in_ticket_find('id', $ticket_id, $pick);
            };
        }

        $result = pg_check_in_run($find, $pick, $user, $event_access);
        $ticket = is_array($result['ticket']) ? pg_check_in_with_kinds(array($result['ticket']))[0] : null;

        // "valid" only when this request's UPDATE marked the ticket used, so
        // two phones scanning one ticket announce it once.
        if (($result['answer'] === 'valid') && is_array($ticket)) {
            pg_announce('ticket.checked_in', pg_check_in_ticket_event($ticket));
        }

        $text = pg_check_in_answer_text($result['answer'], $ticket,
            ($result['answer'] === 'other') ? pg_check_in_ticket_for($ticket) : '');
        $entry = is_array($ticket) ? pg_check_in_day_answer($result['answer'], $ticket, $pick, time()) : null;
        $text['detail'] = pg_check_in_detail_join(array($entry['text'] ?? '', $text['detail'], $ended));
        $text['timing'] = $entry['pill'] ?? '';

        // A day has no entry of a date taken off the calendar: its ticket is
        // told so, as under the date itself.
        if (($pick['kind'] === 'day') && ($result['answer'] === 'other') && ((int) $ticket['calendar_event_id'] > 0) && empty($ticket['series_dates'])
            && pg_calendar_event_date_gone_now((int) $ticket['calendar_event_id'], (int) $ticket['recurrence_number'])) {
            $text['detail'] = pg_check_in_detail_join(array($text['detail'], lang('This date was taken off the calendar: nobody can be checked in.')));
        }

        $of_pick = is_array($ticket) && pg_check_in_ticket_matches($ticket, $pick);

        event_check_in_json(array(
            'ok'     => true,
            'answer' => $result['answer'],
            'text'   => $text,
            'ticket' => $of_pick ? array('id' => (int) $ticket['id'], 'state' => (string) $ticket['state']) : null,
            'row'    => $of_pick ? pg_check_in_row_now($ticket, $pick, $result['answer']) : null,
            'counts' => $counts_out(),
        ));
    }

    if ($request === 'undo') {
        $ticket = pg_check_in_ticket_find('id', $ticket_id, $pick);

        if (!pg_check_in_may_undo($user) || !is_array($ticket) || !pg_check_in_ticket_matches($ticket, $pick)
            || !pg_check_in_allowed((int) $ticket['calendar_event_id'], $user, $event_access)) {
            event_check_in_json(array('ok' => false, 'code' => 'denied', 'message' => lang('Only a manager can undo a check-in.')), 403);
        }

        // A series ticket loses its entry on the pick's date only.
        $undo_date = pg_check_in_series_date($ticket, $pick);
        $undone = pg_check_in_undo($ticket_id, null, $undo_date);

        // The guest was not there: a satisfaction survey still waiting for
        // the ticket is not sent, unless a series ticket was entered on
        // another date.
        if ($undone && pg_check_in_undo_cancels_survey($undo_date, ($undo_date === null) ? 0 : count(pg_event_ticket_checkins(array($ticket_id))))) {
            pg_check_in_survey_after_undo($ticket);
        }

        $ticket = pg_check_in_ticket_find('id', $ticket_id, $pick);

        event_check_in_json(array(
            'ok'      => true,
            'undone'  => $undone,
            'row'     => is_array($ticket) ? pg_check_in_row_now($ticket, $pick) : null,
            'message' => $undone ? lang('Check-in undone.') : lang('This ticket was not checked in.'),
            'counts'  => $counts_out(),
        ));
    }

    event_check_in_json(array('ok' => false, 'code' => 'request', 'message' => lang('Unknown request.')), 400);
}

$picks = pg_event_tickets_ready() ? pg_check_in_picks($user) : array();
$selected = pg_event_tickets_ready() ? pg_check_in_pick_asked($_GET['pick'] ?? null, $_GET['event'] ?? null, $picks) : null;

// The address of a day that is over opens the day that runs; its file can
// still be read.
if (($selected !== null) && ($selected['kind'] === 'day')) {
    $selected = pg_check_in_pick_with_day($selected, $user);

    if (!isset($_GET['csv']) && !pg_check_in_day_open($selected, time())) {
        $selected = pg_check_in_pick_with_day(pg_check_in_pick_parse('d-' . date('Y-m-d')), $user);
    }
}

$selected_value = ($selected !== null) ? pg_check_in_pick_value($selected) : '';
$selected_show = pg_check_in_list_show($_GET['show'] ?? null);

if (isset($_GET['csv'])) {
    if (($selected === null) || !pg_check_in_pick_allowed($selected, $user, $event_access)) {
        output_error(lang('Access denied.'), 403);
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/export_hold.php');

    pg_list_excel_capture(($selected['kind'] === 'day')
        ? array(4 => 'number', 5 => 'number', 7 => 'date')
        : array(3 => 'number', 4 => 'number', 6 => 'date'), (lang(array('string' => 'Guests (invited)', 'if_known' => true)) ?? lang('Guests')));
    pg_export_hold_start();

    echo "\xEF\xBB\xBF";
    pg_check_in_export_print($selected, array(
        'show' => $selected_show,
        'q'    => (isset($_GET['q']) && is_string($_GET['q'])) ? $_GET['q'] : '',
    ));

    pg_export_hold_send(pg_csv_download_headers('guests.csv'));
    exit();
}

// A date asked for that the pick list leaves out is added to it: its guests
// are read after the day too, and one off the calendar says so.
if (($selected !== null) && !in_array($selected_value, array_column($picks, 'value'), true)
    && pg_check_in_pick_allowed($selected, $user, $event_access)) {
    $outside = pg_check_in_pick_outside($selected);

    if ($outside !== null) {
        $picks[] = $outside;
    }
}

$options = '<option value="">' . h(lang('Choose…')) . '</option>';

foreach ($picks as $pick) {
    $options .= '<option value="' . h($pick['value']) . '"' . (($pick['value'] === $selected_value) ? ' selected' : '') . '>'
        . h($pick['label'] . (($pick['detail'] !== '') ? ' — ' . $pick['detail'] : '')) . '</option>';
}

$texts = array(
    'scan'        => lang('Scan with camera'),
    'stop'        => lang('Stop camera'),
    'aim'         => lang('Hold the ticket\'s QR code in front of the camera.'),
    'camera'      => pg_qr_scan_texts(
        lang('Type the code instead.'),
        lang('The camera could not be opened. Allow it for this site, or type the code.'),
        lang('This browser cannot read QR codes with the camera. Type the code instead.')),
    'failed'      => lang('No answer came. Check the connection; the ticket may already be checked in, so scan it again to see.'),
    'checking'    => lang('Checking…'),
    'several'     => lang('Several tickets in view'),
    'several_help' => lang('Show one ticket at a time: hold the guest\'s own code in front of the camera, or cover the others.'),
    'loading'     => lang('Loading…'),
    'list_failed' => lang('The list did not load. Check the connection and load it again.'),
    'more'        => lang('Load more'),
    'check_in'    => lang('Check in'),
    'undo'        => lang('Undo check-in'),
    'move'        => lang('Move to another date'),
    'undone'      => lang('Not checked in'),
    'entry_in'    => lang('{var:1} of {var:2} checked in'),
);

if (!pg_event_tickets_ready()) {
    $body = '<div class="pg-card p-5"><p class="pg-text-2 mb-0">' . h(lang('Tickets are not set up on this site.')) . '</p></div>';
} elseif (!$picks) {
    $body = '<div class="pg-card p-5"><h2 class="pg-title-section">' . h(lang('No tickets sold yet')) . '</h2>'
        . '<p class="pg-text-2 mb-0">' . h(lang('Event dates and ticket products appear here once you can check in at least one of their tickets.')) . '</p></div>';
} else {
    $file_url = 'event_check_in.php?pick=' . rawurlencode($selected_value) . '&show=' . $selected_show . '&csv=1';
    $filters = '';

    foreach (array('all' => lang('All'), 'not_in' => lang('Not checked in'), 'in' => lang('Checked in')) as $value => $label) {
        $filters .= '<button type="button" class="pg-seg-item" id="check_in_show_' . $value . '" aria-pressed="' . (($value === $selected_show) ? 'true' : 'false') . '">' . h($label) . '</button>';
    }

    $body = '
    <div class="pg-card p-5 mb-4">
        <label class="pg-field-label" for="check_in_pick">' . h(lang('Event or ticket product')) . '</label>
        <select class="pg-input" id="check_in_pick">' . $options . '</select>
        <p class="pg-text-2 mt-3 mb-0" id="check_in_counts" aria-live="polite"></p>
    </div>
    <div class="pg-card p-5 mb-4 pg-print-none d-none" id="check_in_day_over" role="status">
        <p class="mb-0" id="check_in_day_over_text"></p>
        <button type="button" class="pg-button pg-button-fill w-100 mt-3" id="check_in_day_open">' . h(lang('Show today\'s entries')) . '</button>
    </div>
    <div id="check_in_work" class="d-none" style="scroll-margin-top:5rem;">
        <div class="pg-card p-5 mb-4 pg-print-none d-none" id="check_in_answer" role="status" aria-live="assertive" style="scroll-margin-block:5rem 1rem;background-image:linear-gradient(color-mix(in srgb,var(--pg-tone) 24%,transparent),color-mix(in srgb,var(--pg-tone) 24%,transparent));">
            <span class="pg-pill" id="check_in_answer_pill"></span>
            <span class="pg-pill pg-tone-amber d-none" id="check_in_answer_timing"></span>
            <span class="pg-pill pg-tone-gray d-none" id="check_in_answer_awaiting"></span>
            <h2 class="pg-title-screen mt-2 mb-1" id="check_in_answer_title"></h2>
            <p class="mb-0" id="check_in_answer_detail"></p>
            ' . (pg_check_in_may_undo($user) ? '<button type="button" class="pg-button pg-button-ghost pg-button-sm mt-3 d-none" id="check_in_undo">' . h($texts['undo']) . '</button>' : '') . '
        </div>
        <div class="pg-card p-5 mb-4 pg-print-none">
            <video id="check_in_video" class="w-100 d-none mb-3" style="aspect-ratio:1;object-fit:cover;border-radius:var(--pg-radius-card);" muted playsinline aria-label="' . h(lang('Camera')) . '"></video>
            <div class="d-flex flex-wrap gap-2 mb-3">
                <button type="button" class="pg-button pg-button-fill flex-grow-1" id="check_in_camera"><span class="bi bi-qr-code-scan" aria-hidden="true"></span> <span class="pg-btn-label">' . h($texts['scan']) . '</span></button>
            </div>
            <form id="check_in_code_form" class="d-flex gap-2 align-items-end" autocomplete="off">
                <div class="flex-grow-1">
                    <label class="pg-field-label" for="check_in_code">' . h(lang('Ticket code')) . '</label>
                    <input type="text" class="pg-input" id="check_in_code" placeholder="XXXX-XXXX-XXXX" autocapitalize="characters" spellcheck="false" inputmode="text">
                </div>
                <button type="submit" class="pg-button pg-button-quiet">' . h(lang('Check')) . '</button>
            </form>
            <p class="pg-field-help mt-2 mb-0" id="check_in_hint" aria-live="polite"></p>
        </div>
        <section class="pg-card p-5 mb-4 pg-print-none d-none" id="check_in_entries_card" aria-labelledby="check_in_entries_title">
            <h2 class="pg-title-section mb-3" id="check_in_entries_title">' . h(lang('Entries of the day')) . '</h2>
            <div id="check_in_entries" class="position-relative overflow-x-auto" role="region" tabindex="0" aria-labelledby="check_in_entries_title">
                <ul class="list-unstyled d-flex gap-2 mb-0 p-1" id="check_in_entries_list"></ul>
            </div>
        </section>
        <section class="pg-card p-5 mb-4" aria-labelledby="check_in_list_title">
            <div class="d-flex align-items-center gap-2 mb-3">
                <h2 class="pg-title-section flex-grow-1 mb-0" id="check_in_list_title">' . h((lang(array('string' => 'Guests (invited)', 'if_known' => true)) ?? lang('Guests'))) . '</h2>
                <button type="button" class="pg-icon-button pg-print-none" id="check_in_reload" title="' . h(lang('Load again')) . '" aria-label="' . h(lang('Load again')) . '"><span class="bi bi-arrow-clockwise" aria-hidden="true"></span></button>
            </div>
            <input type="search" class="pg-input mb-3" id="check_in_search" aria-label="' . h(lang('Search guests')) . '" placeholder="' . h(lang('Name, phone, order or member number')) . '" autocomplete="off">
            <div class="pg-seg pg-seg-tall pg-seg-wrap mb-3" role="group" aria-label="' . h(lang('Filter guests')) . '">' . $filters . '</div>
            <div id="check_in_notes" class="pg-text-2"></div>
            <p class="visually-hidden" id="check_in_said" role="status"></p>
            <div id="check_in_results"></div>
            <p class="pg-text-2 mt-3 mb-0 d-none" id="check_in_list_note" role="status"></p>
            <button type="button" class="pg-button pg-button-quiet w-100 mt-3 d-none" id="check_in_more">' . h($texts['more']) . '</button>
            <div id="check_in_member" class="pg-print-none" role="status"></div>
            <div class="d-flex flex-wrap gap-2 mt-3 pg-print-none">
                <a class="pg-button pg-button-ghost" id="check_in_csv" href="' . h($file_url) . '"><i class="bi bi-filetype-csv" aria-hidden="true"></i>' . h(lang('Download CSV')) . '</a>
                <span id="check_in_excel">' . pg_list_excel_link($file_url, 'pg-button pg-button-ghost') . '</span>
            </div>
        </section>
    </div>';
}

echo
pg_page_shell(array(
        'title'               => lang('Ticket check-in'),
        'extra classes'       => 'pg-check-in',
        'icon'                => 'store',
        'heading'             => lang('Ticket check-in'),
        'heading_description' => lang('Pick the event\'s date or the ticket product, then scan each ticket\'s QR code, type its code or find the guest in the list.'),
        'breadcrumb'          => array(array('label' => lang('Ticket check-in'))),
    )) . '
<main id="content" class="container-fluid">
    <div id="check_in" class="mx-auto" style="max-width:36rem;"
        data-texts="' . h(json_encode($texts, JSON_UNESCAPED_UNICODE)) . '">
        ' . $body . '
    </div>
</main>
' . pg_event_ticket_move_dialog() . '
' . pg_qr_scan_script() . '
<script src="' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/assets/js/event_check_in.js?v=' . @filemtime(PG_FUNCTIONS_DIR . '/assets/js/event_check_in.js') . '"></script>
' .
output_footer();
