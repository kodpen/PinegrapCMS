<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The holder's side of the event tickets (includes/fn/event_tickets.php):
 * the tickets page tickets.php, opened by the signed link of the tickets
 * mail (?o=<order id>&t=<token>) or from the my account widget's tickets
 * section (widgets_event_tickets.php).
 *
 * The page draws every ticket of the order: its QR (pg_qr_svg(), inline
 * only), its code written out, the event's name, date and place or the
 * product's name, the guest's name the product form asked for that unit
 * (else the buyer's), "Add to calendar" for an event, and Print. A code is
 * drawn again from the row under the tickets key; when its hash is not the
 * row's, or the ticket is void, no QR is drawn.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_line_title.php');

require_once(PG_FUNCTIONS_DIR . '/includes/fn/calendar_event_changed.php');

require_once(PG_FUNCTIONS_DIR . '/includes/fn/event_ticket_form.php');

/**
 * Whether one address opened tickets pages too often (the firewall's
 * counters, which work with the firewall off): 120 in five minutes.
 *
 * @return int 0, or the window in seconds to wait
 */
function pg_event_tickets_page_throttled()
{
    if (!function_exists('waf_rate_exceeded') || !function_exists('waf_client_ip') || !function_exists('waf_ip_subject')) {
        return 0;
    }

    $ip = (string) waf_client_ip();

    if (($ip === '') || (function_exists('waf_ip_is_counted') && !waf_ip_is_counted($ip))) {
        return 0;
    }

    if (!waf_rate_exceeded(waf_ip_subject($ip), 'event_tickets_page', 120, 300)) {
        return 0;
    }

    if (function_exists('waf_text_log')) {
        waf_text_log('DENY', $ip, array('status' => 429, 'rule' => 'rate-event-tickets-page'));
    }

    return 300;
}

/**
 * The order a tickets link opens: the link's token checked first, then the
 * order read; null for a wrong token, an order that is gone or one that
 * holds no tickets.
 *
 * @param mixed $order_id ?o=
 * @param mixed $token    ?t=
 * @return array|null id, order_number, order_date, status, billing_first_name, billing_last_name, billing_country
 */
function pg_event_tickets_page_find($order_id, $token)
{
    if (!is_scalar($order_id) || !preg_match('/^\d{1,10}$/', (string) $order_id) || !is_string($token)) {
        return null;
    }

    if (!pg_event_tickets_ready()) {
        return null;
    }

    $key = pg_event_tickets_key();

    if (!pg_event_tickets_link_token_valid((int) $order_id, $token, $key) && !pg_event_tickets_link_token_valid((int) $order_id, $token, $key, true)) {
        return null;
    }

    $order = db_item(
        "SELECT id, order_number, order_date, status, billing_first_name, billing_last_name, billing_country, billing_email_address
        FROM orders
        WHERE (id = '" . (int) $order_id . "')
            AND EXISTS (SELECT 1 FROM event_tickets WHERE event_tickets.order_id = orders.id)");

    if (!is_array($order) || !pg_event_tickets_link_token_valid((int) $order_id, $token, $key, pg_privacy_order_erased($order))) {
        return null;
    }

    unset($order['billing_email_address']);

    return $order;
}

/**
 * An order's tickets with their line's product, in line and unit order; those
 * a reservation lost when it was made smaller are not among them.
 *
 * @param int $order_id
 * @return array rows of event_tickets with product_title
 */
function pg_event_tickets_page_rows($order_id)
{
    return (array) db_items(
        "SELECT
            event_tickets.id,
            event_tickets.order_item_id,
            event_tickets.unit,
            event_tickets.product_id,
            event_tickets.calendar_event_id,
            event_tickets.recurrence_number,
            event_tickets.code_salt,
            event_tickets.code_hash,
            event_tickets.state,
            event_tickets.used_at,
            COALESCE(NULLIF(" . pg_order_line_title_sql() . ", ''), order_items.product_name, '') AS product_title
        FROM event_tickets
        LEFT JOIN order_items ON order_items.id = event_tickets.order_item_id
        LEFT JOIN products ON products.id = event_tickets.product_id
        WHERE (event_tickets.order_id = '" . (int) $order_id . "') AND " . pg_event_ticket_unit_stands_sql() . "
        ORDER BY event_tickets.order_item_id, event_tickets.unit");
}

/**
 * The variable names of a product form's fields that hold the guest's first
 * name, last name, or whole name, as regular expressions that PHP
 * (preg_match()) and MySQL (REGEXP) both read, on the name in lower case.
 * The words of the panel's languages, whole words only.
 */
define('PG_EVENT_TICKET_FIRST_NAME_PATTERN', '(^|[^a-z0-9])(first[^a-z0-9]?name|given[^a-z0-9]?name|forename|vorname|prenom|nombre|nome|ad|adi)($|[^a-z0-9])');
define('PG_EVENT_TICKET_LAST_NAME_PATTERN', '(^|[^a-z0-9])(last[^a-z0-9]?name|family[^a-z0-9]?name|surname|nachname|nom|apellidos?|cognome|sobrenome|soyad|soyadi)($|[^a-z0-9])');
define('PG_EVENT_TICKET_WHOLE_NAME_PATTERN', '((^|[^a-z0-9])(full[^a-z0-9]?name|name|isim)($|[^a-z0-9]))|((^|[^a-z0-9])(guest|attendee|participant)([^a-z0-9]?[0-9]+)?$)|(^(candidate|examinee|pupil|learner|aday)([^a-z0-9]?[0-9]+)?$)');

/**
 * The names that are not the guest's of today: a firm, an event, the person
 * to call, the table or the friend to sit with, a name from before. A school
 * or an examination is one unless a person's word follows it
 * ("exam_candidate_name"). Read by PHP alone, on the name in plain letters.
 */
define('PG_EVENT_TICKET_OTHER_NAME_PATTERN', '(^|[^a-z0-9])(company|firm|firma|organi[sz]ation|employer|business|sirket|kurum|entreprise|empresa|team|takim|event|etkinlik|product|urun|emergency|acil|table|masa|friends?|arkadas|teacher|ogretmen|maiden|kizlik|former|previous|onceki|birth|naissance|(school|university|college|exam|examination|course|class|okul|universite|kolej|sinav|kurs|sinif|ecole|examen|cours|schule|pruefung|escuela|curso|scuola|esame|corso)(?![^a-z0-9]+(candidate|examinee|pupil|student|learner|guest|attendee|participant|aday|ogrenci)))($|[^a-z0-9])');

/** Every field pg_event_ticket_guest_name() may read, for a search in SQL. */
define('PG_EVENT_TICKET_GUEST_FIELD_PATTERN', '(' . PG_EVENT_TICKET_FIRST_NAME_PATTERN . ')|(' . PG_EVENT_TICKET_LAST_NAME_PATTERN . ')|(' . PG_EVENT_TICKET_WHOLE_NAME_PATTERN . ')');

/**
 * Which part of the guest's name a product form field asks for, by its
 * variable name. Pure.
 *
 * @param string $name
 * @return string 'first', 'last', 'whole' or '' for another question
 */
function pg_event_ticket_name_part($name)
{
    $name = strtolower(strtr((string) $name, array('é' => 'e', 'É' => 'e', 'ı' => 'i', 'İ' => 'i', 'ş' => 's', 'Ş' => 's', 'ö' => 'o', 'Ö' => 'o', 'ü' => 'u', 'Ü' => 'u', 'ğ' => 'g', 'Ğ' => 'g')));

    if (preg_match('/' . PG_EVENT_TICKET_OTHER_NAME_PATTERN . '/', $name)) {
        return '';
    }

    $first = (preg_match('/' . PG_EVENT_TICKET_FIRST_NAME_PATTERN . '/', $name) === 1);
    $last = (preg_match('/' . PG_EVENT_TICKET_LAST_NAME_PATTERN . '/', $name) === 1);

    // One field for both ("ad_soyad", "name_surname") holds the whole name.
    if (($first && $last) || preg_match('/(^|[^a-z0-9])name[^a-z0-9]+(and[^a-z0-9]+)?surname($|[^a-z0-9])/', $name)) {
        return 'whole';
    }

    if ($first || $last) {
        return $first ? 'first' : 'last';
    }

    return preg_match('/' . PG_EVENT_TICKET_WHOLE_NAME_PATTERN . '/', $name) ? 'whole' : '';
}

/**
 * The names of somebody who answers for the guest: a child's parent, the
 * doctor, the contact. Read by PHP alone, on the name in lower case.
 */
define('PG_EVENT_TICKET_RELATION_NAME_PATTERN', '(^|[^a-z0-9])(parents?|guardians?|mothers?|fathers?|mum|mom|dad|carer|caregiver|doctors?|physician|contact|buyer|payer|veli|velisi|anne|baba|doktor|hekim|eltern|elternteil|mutter|vater|arzt|padres?|madre|tutor|medico|mere|pere|medecin)($|[^a-z0-9])');

/**
 * Whether a product form field asks for the name of somebody who answers
 * for the guest ("parent_name", "doctor_name"), by its variable name. Pure.
 *
 * @param string $name
 * @return bool
 */
function pg_event_ticket_name_of_relation($name)
{
    $name = strtolower(strtr((string) $name, array('é' => 'e', 'è' => 'e')));

    return preg_match('/' . PG_EVENT_TICKET_RELATION_NAME_PATTERN . '/', $name) === 1;
}

/**
 * The guest's name a product form answer gives: the first and last name
 * fields mapped to the contact, else those whose variable names say so (the
 * panel maps no product form field to a contact), else a field that holds
 * the whole name. A parent's, a doctor's or a contact's name is read only
 * when the form gives no other. Pure.
 *
 * @param array $fields rows of name (the variable name), data, contact_field
 * @return string '' when the form asked for no name
 */
function pg_event_ticket_guest_name(array $fields)
{
    $own = array_filter($fields, function ($field) {
        return !pg_event_ticket_name_of_relation($field['name'] ?? '');
    });

    if (count($own) < count($fields)) {
        $name = pg_event_ticket_guest_name($own);

        if ($name !== '') {
            return $name;
        }
    }

    $mapped = array('first' => '', 'last' => '');
    $named = array('first' => '', 'last' => '', 'whole' => '');

    foreach ($fields as $field) {
        $data = trim((string) ($field['data'] ?? ''));

        if ($data === '') {
            continue;
        }

        $contact = (string) ($field['contact_field'] ?? '');

        if (($contact === 'first_name') || ($contact === 'last_name')) {
            $part = substr($contact, 0, -5);
            $mapped[$part] = ($mapped[$part] === '') ? $data : $mapped[$part];

            continue;
        }

        $part = pg_event_ticket_name_part((string) ($field['name'] ?? ''));

        if (($part !== '') && ($named[$part] === '')) {
            $named[$part] = $data;
        }
    }

    $contact_name = trim($mapped['first'] . ' ' . $mapped['last']);

    if ($contact_name !== '') {
        return $contact_name;
    }

    // A whole name beside only one of the two parts says more than the part.
    if (($named['whole'] !== '') && (($named['first'] === '') || ($named['last'] === ''))) {
        return $named['whole'];
    }

    return trim($named['first'] . ' ' . $named['last']);
}

/**
 * The guests' names of an order's lines, from their product forms:
 * order item id => unit => name, a unit without a form of its own reading
 * nothing (the buyer's name stands in).
 *
 * @param int[] $order_item_ids
 * @return array
 */
function pg_event_tickets_page_guests(array $order_item_ids)
{
    $ids = array_values(array_unique(array_filter(array_map('intval', $order_item_ids))));

    if (!$ids) {
        return array();
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/bundle_part_forms.php');

    return pg_event_tickets_guest_names_from_rows((array) db_items(
        "SELECT form_data.order_item_id, form_data.quantity_number, form_data.name, form_data.data, form_fields.contact_field
        FROM form_data
        LEFT JOIN form_fields ON form_fields.id = form_data.form_field_id
        WHERE form_data.order_item_id IN (" . implode(',', $ids) . ")" . pg_form_data_part_sql(0) . "
        ORDER BY form_data.id"));
}

/**
 * The guests' names in the product form answers of some order lines, by
 * pg_event_ticket_guest_name(): order item id => unit => name, a unit whose
 * form names nobody left out. Pure.
 *
 * @param array $rows form_data order_item_id, quantity_number, name, data,
 *                    with the field's contact_field, in form_data id order
 * @return array
 */
function pg_event_tickets_guest_names_from_rows(array $rows)
{
    $forms = array();

    foreach ($rows as $row) {
        $forms[(int) $row['order_item_id']][(int) $row['quantity_number']][] = $row;
    }

    $names = array();

    foreach ($forms as $item_id => $units) {
        foreach ($units as $unit => $fields) {
            $name = pg_event_ticket_guest_name($fields);

            if ($name !== '') {
                $names[$item_id][$unit] = $name;
            }
        }
    }

    return $names;
}

/**
 * One ticket as its page shows it. The code is drawn again from the row
 * and shown only when its hash is the row's; a void ticket shows none.
 * Pure.
 *
 * @param array  $row     a pg_event_tickets_page_rows() row
 * @param string $key     the tickets key
 * @param array  $context event (name, when, place, ics_url, over), guest, buyer,
 *                        number and count (this ticket's place in the order),
 *                        used_on (the check-in's date written out),
 *                        order_cancelled (false: a void ticket was returned),
 *                        gone (its date is no longer on the calendar),
 *                        admits (how many people it admits, for a ticket of
 *                        an event that sells several kinds)
 * @return array state, code, show_code, title, when, place, name, number,
 *               count, used_on, void_why (cancelled or returned), over (a
 *               valid ticket whose event has passed), gone (a valid ticket
 *               whose date is no longer on the calendar), ics_url, kind
 *               (its kind and how many people it admits, '' where the event
 *               sells one product)
 */
function pg_event_ticket_view(array $row, $key, array $context)
{
    $state = in_array((string) ($row['state'] ?? ''), array('valid', 'used', 'void'), true) ? (string) $row['state'] : 'void';
    $code = pg_event_ticket_code((int) ($row['order_item_id'] ?? 0), (int) ($row['unit'] ?? 0), (string) ($row['code_salt'] ?? ''), (string) $key);
    $matches = ($code !== '') && hash_equals((string) ($row['code_hash'] ?? ''), pg_event_ticket_code_hash($code));
    $event = (array) ($context['event'] ?? array());
    $guest = trim((string) ($context['guest'] ?? ''));
    // The page passes no language pass of its own, so the product's name is
    // looked up here, as the shop's pages show it.
    $product = (string) pg_tr_data_text((string) ($row['product_title'] ?? ''));

    return array(
        'state'     => $state,
        'code'      => ($matches && ($state !== 'void')) ? $code : '',
        'show_code' => $matches && ($state !== 'void'),
        'title'     => ((string) ($event['name'] ?? '') !== '') ? (string) $event['name'] : $product,
        'when'      => (string) ($event['when'] ?? ''),
        'kind'      => (($context['admits'] ?? '') === '') ? '' : (($product !== '') ? $product . ' · ' : '') . $context['admits'],
        'place'     => (string) ($event['place'] ?? ''),
        'name'      => ($guest !== '') ? $guest : trim((string) ($context['buyer'] ?? '')),
        'number'    => (int) ($context['number'] ?? 1),
        'count'     => (int) ($context['count'] ?? 1),
        'used_on'   => ($state === 'used') ? (string) ($context['used_on'] ?? '') : '',
        'void_why'  => ($state !== 'void') ? '' : ((($context['order_cancelled'] ?? true) === false) ? 'returned' : 'cancelled'),
        'over'      => ($state === 'valid') && !empty($event['over']),
        'gone'      => ($state === 'valid') && empty($event['over']) && !empty($context['gone']),
        'ics_url'   => (($state === 'void') || !empty($event['over']) || !empty($context['gone'])) ? '' : (string) ($event['ics_url'] ?? ''),
    );
}

/**
 * When an event's occurrence takes place, written in the site's date
 * format, which is the page's language's (numbers, so no English day or
 * month name on a page in another language): the start's date, its time
 * when shown, and the end's time (with its date when it ends on another
 * day). An all-day event gives its days only. Pure.
 *
 * @param array  $event       all_day, start_date_and_time, end_date_and_time,
 *                            show_start_time, show_end_time (get_calendar_event())
 * @param string $date_format a date() format
 * @param string $time_format a date() format
 * @return string
 */
function pg_event_ticket_when(array $event, $date_format, $time_format)
{
    $start = strtotime((string) ($event['start_date_and_time'] ?? ''));
    $end = strtotime((string) ($event['end_date_and_time'] ?? ''));

    if ($start === false) {
        return '';
    }

    $end = (($end === false) || ($end < $start)) ? $start : $end;
    $other_day = date('Y-m-d', $end) !== date('Y-m-d', $start);
    $all_day = ((string) ($event['all_day'] ?? '0') === '1');
    $show_start = !$all_day && !empty($event['show_start_time']);
    $show_end = !$all_day && !empty($event['show_end_time']);

    $when = date($date_format, $start) . ($show_start ? ' ' . date($time_format, $start) : '');

    if ($other_day || $show_end) {
        $until = trim(($other_day ? date($date_format, $end) : '') . ($show_end ? ' ' . date($time_format, $end) : ''));
        $when .= ' – ' . $until;
    }

    return $when;
}

/**
 * When a series takes place, for a series ticket: its first and last date
 * in the site's date format and, when shown, the times of its dates (taken
 * from the first). Pure.
 *
 * @param array  $first       get_calendar_event() of the first date
 * @param array  $last        get_calendar_event() of the last date
 * @param string $date_format a date() format
 * @param string $time_format a date() format
 * @return string
 */
function pg_event_ticket_series_when(array $first, array $last, $date_format, $time_format)
{
    $start = strtotime((string) ($first['start_date_and_time'] ?? ''));
    $last_start = strtotime((string) ($last['start_date_and_time'] ?? ''));
    $end = strtotime((string) ($first['end_date_and_time'] ?? ''));

    if ($start === false) {
        return '';
    }

    $when = date($date_format, $start) . ((($last_start !== false) && ($last_start > $start)) ? ' – ' . date($date_format, $last_start) : '');
    $all_day = ((string) ($first['all_day'] ?? '0') === '1');

    if (!$all_day && !empty($first['show_start_time'])) {
        $when .= ', ' . date($time_format, $start)
            . ((!empty($first['show_end_time']) && ($end !== false) && ($end > $start)) ? ' – ' . date($time_format, $end) : '');
    }

    return $when;
}

/**
 * Whether an event is over: a whole day after its end, so an all-day event
 * lasts its last day and one that runs late, or shows no end, is not called
 * over at the door. False without a date. Pure.
 *
 * @param array $event get_calendar_event()
 * @param int   $now
 * @return bool
 */
function pg_event_ticket_event_over(array $event, $now)
{
    $start = strtotime((string) ($event['start_date_and_time'] ?? ''));
    $end = strtotime((string) ($event['end_date_and_time'] ?? ''));
    $end = max((int) $start, (int) $end);

    return ($end > 0) && ((int) $now >= $end + 86400);
}

/**
 * The parts of one VEVENT each of several calendar files holds, as one
 * file: the first file's head, every event, one end. Pure.
 *
 * @param string[] $files pg_calendar_event_ics() of one date each
 * @return string
 */
function pg_event_tickets_ics_merge(array $files)
{
    $head = '';
    $events = '';

    foreach (array_values($files) as $i => $file) {
        $begin = strpos((string) $file, "BEGIN:VEVENT\r\n");
        $end = strrpos((string) $file, "END:VEVENT\r\n");

        if (($begin === false) || ($end === false)) {
            continue;
        }

        if ($head === '') {
            $head = substr($file, 0, $begin);
        }

        $events .= substr($file, $begin, $end + strlen("END:VEVENT\r\n") - $begin);
    }

    return ($head === '') ? '' : $head . $events . "END:VCALENDAR\r\n";
}

/**
 * The event a series ticket is for, as its page writes it: name, its first
 * and last date, the place; null when the event gives no series tickets.
 *
 * @param int $event_id
 * @return array|null name, when, place, over, event (its first date), dates
 */
function pg_event_tickets_page_series($event_id)
{
    $series = pg_event_ticket_series((int) $event_id);
    $first = ($series !== null) ? pg_event_tickets_page_event((int) $event_id, (int) reset($series['dates'])) : null;

    if ($first === null) {
        return null;
    }

    $last = get_calendar_event((int) $event_id, (int) end($series['dates']));
    $first['when'] = pg_event_ticket_series_when($first['event'], is_array($last) ? $last : $first['event'], pg_sw_default_date_format('date'),
        (defined('TIME_FORMAT') && (TIME_FORMAT == 'twelve_hours')) ? 'g:i A' : 'H:i');
    $first['over'] = pg_event_ticket_event_over(is_array($last) ? $last : $first['event'], time());
    $first['dates'] = $series['dates'];

    return $first;
}

/**
 * The event a ticket is for, as its page writes it: name, the date and
 * time range, the place; null when the event is gone. The pair is the
 * ticket's event and occurrence.
 *
 * @param int $event_id
 * @param int $recurrence_number
 * @return array|null name, when, place, over, event (get_calendar_event())
 */
function pg_event_tickets_page_event($event_id, $recurrence_number)
{
    if ((int) $event_id <= 0) {
        return null;
    }

    $event = get_calendar_event((int) $event_id, (int) $recurrence_number);

    if (!is_array($event)) {
        return null;
    }

    // Whether the times are shown: kept on the event, not returned above.
    $event += (array) db_item("SELECT show_start_time, show_end_time FROM calendar_events WHERE id = '" . (int) $event_id . "'");

    return array(
        'name'  => trim((string) $event['name']),
        'when'  => pg_event_ticket_when($event, pg_sw_default_date_format('date'),
            (defined('TIME_FORMAT') && (TIME_FORMAT == 'twelve_hours')) ? 'g:i A' : 'H:i'),
        'place' => trim(html_entity_decode(pg_text_without_tags($event['location']), ENT_QUOTES, 'UTF-8')),
        'over'  => pg_event_ticket_event_over($event, time()),
        'event' => $event,
    );
}

/**
 * The views of an order's tickets for its page: each with its event, its
 * guest and its place in the order.
 *
 * @param array  $order    pg_event_tickets_page_find()
 * @param string $base_url the page's signed address (for "Add to calendar")
 * @return array pg_event_ticket_view() rows
 */
function pg_event_tickets_page_views(array $order, $base_url)
{
    $rows = pg_event_tickets_page_rows((int) $order['id']);
    $key = pg_event_tickets_key();
    $guests = pg_event_tickets_page_guests(array_column($rows, 'order_item_id'));
    $buyer = pg_person_name($order['billing_first_name'], $order['billing_last_name'], $order['billing_country'] ?? '');
    $date_format = pg_sw_default_date_format('date and time');
    $events = array();
    $gone = array();
    $views = array();
    $count = count($rows);

    foreach (array_values($rows) as $i => $row) {
        $event = array();
        $event_id = (int) $row['calendar_event_id'];
        $pair = $event_id . '-' . (int) $row['recurrence_number'];

        if ($event_id > 0) {
            // A series ticket is for the whole series: its first and last date.
            if (!array_key_exists($pair, $events)) {
                $events[$pair] = pg_event_ticket_row_is_series($row)
                    ? pg_event_tickets_page_series($event_id)
                    : pg_event_tickets_page_event($event_id, (int) $row['recurrence_number']);
                $gone[$pair] = pg_calendar_event_date_gone_now($event_id, (int) $row['recurrence_number']);
            }

            if ($events[$pair] !== null) {
                $event = $events[$pair];
                // This page never passes the translation of a site's page.
                $event['name'] = pg_tr_data_text($event['name']);
                $event['place'] = pg_tr_data_text($event['place']);
                $event['ics_url'] = $base_url . '&ics=' . $pair;
            }
        }

        $views[] = pg_event_ticket_view($row, $key, array(
            'event'   => $event,
            'gone'    => $gone[$pair] ?? false,
            'guest'   => $guests[(int) $row['order_item_id']][(int) $row['unit']] ?? '',
            'buyer'   => $buyer,
            'admits'  => (($event_id > 0) && pg_event_ticket_form_on($event_id)) ? pg_event_ticket_admits_text($row) : '',
            'number'  => $i + 1,
            'count'   => $count,
            'used_on' => ((int) $row['used_at'] > 0) ? date($date_format, (int) $row['used_at']) : '',
            // A void ticket of an order that stands was taken by a refunded return.
            'order_cancelled' => ((string) ($order['status'] ?? '') === 'cancelled'),
        ));
    }

    return $views;
}

/**
 * The .ics file of one event of an order's tickets ("&ics=<event>-<date
 * number>"), '' when the order holds no valid or used ticket for it or its
 * date is no longer on the calendar.
 *
 * @param array  $order
 * @param string $pair
 * @return string
 */
function pg_event_tickets_page_ics(array $order, $pair)
{
    if (!is_string($pair) || !preg_match('/^(\d{1,10})-(\d{1,5})$/', $pair, $match)) {
        return '';
    }

    $held = db_value(
        "SELECT COUNT(*) FROM event_tickets
        WHERE (order_id = '" . (int) $order['id'] . "')
            AND (calendar_event_id = '" . (int) $match[1] . "')
            AND (recurrence_number = '" . (int) $match[2] . "')
            AND (state <> 'void')");

    if (((int) $held > 0) && pg_calendar_event_date_gone_now((int) $match[1], (int) $match[2])) {
        return '';
    }

    $series = (((int) $held > 0) && ((int) $match[2] === 0)) ? pg_event_ticket_series((int) $match[1]) : null;

    // A series ticket's file holds every date of the series, each its own
    // event with its own UID.
    if ($series !== null) {
        $files = array();

        foreach (array_slice($series['dates'], 0, 500) as $number) {
            $date = pg_event_tickets_page_event((int) $match[1], (int) $number);

            if ($date !== null) {
                $date['event']['id'] = $date['event']['id'] . '-' . (int) $number;
                $files[] = pg_calendar_event_ics($date['event'], (string) HOSTNAME_SETTING, defined('ORGANIZATION_NAME') ? (string) ORGANIZATION_NAME : '', '');
            }
        }

        return pg_event_tickets_ics_merge($files);
    }

    $event = ((int) $held > 0) ? pg_event_tickets_page_event((int) $match[1], (int) $match[2]) : null;

    if ($event === null) {
        return '';
    }

    // One date of a series: its own UID, its own times, no repeat rule. An
    // event that does not repeat keeps the UID of the event page's file.
    $ics = $event['event'];

    if ((int) ($ics['recurrence'] ?? 0) === 1) {
        $ics['id'] = $ics['id'] . '-' . (int) $match[2];
    }

    return pg_calendar_event_ics($ics, (string) HOSTNAME_SETTING, defined('ORGANIZATION_NAME') ? (string) ORGANIZATION_NAME : '', '');
}

/**
 * One ticket's card. Pure.
 *
 * @param array $view pg_event_ticket_view()
 * @return string HTML
 */
function pg_event_ticket_card_html(array $view)
{
    $badges = array(
        'valid' => array('teal', lang('Valid')),
        'used'  => array('gray', lang('Used')),
        'void'  => array('rose', lang('Voided')),
    );
    $badge = $badges[$view['state']] ?? $badges['void'];

    if (!empty($view['gone'])) {
        $badge = array('amber', lang('Not on the calendar'));
    } elseif (!empty($view['over'])) {
        $badge = array('gray', lang('Event is over'));
    }

    $html = '<article class="pg-card mb-7 pg-ticket' . (($view['state'] === 'void') ? ' pg-ticket-void' : '') . '">'
        . '<div class="p-7"><div class="d-flex flex-wrap gap-7 align-items-start">';

    if ($view['show_code']) {
        $html .= '<div class="pg-ticket-qr flex-shrink-0">'
            . pg_qr_svg($view['code'], 0, array('label' => lang(array('string' => 'QR code of ticket {var:1}', 'vars' => array($view['code'])))))
            . '</div>';
    }

    $html .= '<div class="flex-grow-1 text-break">'
        . '<div class="d-flex flex-wrap align-items-center gap-3 mb-3">'
        . '<span class="pg-pill pg-tone-' . $badge[0] . '">' . h($badge[1]) . '</span>'
        . '<span class="small fg-secondary">' . h(lang(array('string' => 'Ticket {var:1} of {var:2}', 'vars' => array($view['number'], $view['count'])))) . '</span>'
        . '</div>'
        . '<h2 class="h5 mb-3">' . pg_rtl_isolate(h($view['title'])) . '</h2>'
        . '<dl class="mb-0">';

    $facts = array(
        lang('Ticket') => $view['kind'] ?? '',
        lang('Date')  => $view['when'],
        lang('Place') => $view['place'],
        lang('Name')  => $view['name'],
    );

    foreach ($facts as $label => $value) {
        if ($value !== '') {
            $html .= '<dt class="small fg-secondary">' . h($label) . '</dt><dd class="mb-3">' . (($label === lang('Date')) ? h($value) : pg_rtl_isolate(h($value))) . '</dd>';
        }
    }

    if ($view['show_code']) {
        $html .= '<dt class="small fg-secondary">' . h(lang('Ticket code')) . '</dt>'
            . '<dd class="mb-3 font-monospace fs-lg">' . pg_rtl_isolate(h($view['code'])) . '</dd>';
    }

    $html .= '</dl>';

    if ($view['state'] === 'void') {
        $html .= '<p class="mb-0 mt-3">' . h((($view['void_why'] ?? '') === 'returned')
            ? lang('This ticket is void: it was returned. It cannot be used at the entrance.')
            : lang('This ticket is void: its order was cancelled. It cannot be used at the entrance.')) . '</p>';
    } elseif (!empty($view['gone'])) {
        $html .= '<p class="mb-0 mt-3">' . h(lang('This event date is no longer on the calendar. Please contact us about your ticket.')) . '</p>';
    } elseif (!$view['show_code']) {
        $html .= '<p class="mb-0 mt-3">' . h(lang('This ticket cannot be shown here. Please contact us.')) . '</p>';
    } elseif ($view['used_on'] !== '') {
        $html .= '<p class="mb-0 mt-3 fg-secondary">' . h(lang(array('string' => 'Checked in on {var:1}.', 'vars' => array($view['used_on'])))) . '</p>';
    }

    if ($view['ics_url'] !== '') {
        $html .= '<p class="mb-0 mt-5 pg-print-none"><a class="pg-button pg-button-sm pg-button-quiet" href="' . h($view['ics_url']) . '">'
            . '<i class="bi bi-calendar-plus me-3" aria-hidden="true"></i>' . h(lang('Add to calendar')) . '</a></p>';
    }

    return $html . '</div></div></div></article>';
}

/**
 * The tickets page's body: the order, Print, then a card per ticket. Pure.
 *
 * @param array $order pg_event_tickets_page_find()
 * @param array $views pg_event_tickets_page_views()
 * @return string HTML
 */
function pg_event_tickets_page_html(array $order, array $views)
{
    $valid = count(array_filter($views, function ($view) {
        return ($view['state'] === 'valid') && empty($view['over']) && empty($view['gone']);
    }));

    $html = '<main class="container py-7 md:py-12 pg-tickets" style="max-width: 44rem;">'
        . '<div class="d-flex flex-wrap align-items-center justify-content-between gap-5 mb-7">'
        . '<div><h1 class="h4 mb-3"><i class="bi bi-ticket-perforated me-3" aria-hidden="true"></i>' . h(lang('Your tickets')) . '</h1>'
        . '<p class="mb-0 fg-secondary">' . h(lang(array('string' => 'Order #{var:1}', 'vars' => array((string) $order['order_number']))))
        . ' · ' . h(lang(array('string' => '{var:1} ticket{suffix:1}', 'vars' => array(count($views)), 'suffix' => (count($views) === 1) ? '' : 's'))) . '</p></div>'
        . '<button type="button" class="pg-button pg-button-quiet pg-print-none" onclick="window.print()">'
        . '<i class="bi bi-printer me-3" aria-hidden="true"></i>' . h(lang('Print')) . '</button>'
        . '</div>';

    if ($valid > 0) {
        $html .= '<p class="pg-print-none">' . h(lang('Show the QR code of each ticket at the entrance. Keep this link to yourself: whoever holds it can open your tickets.')) . '</p>';
    }

    foreach ($views as $view) {
        $html .= pg_event_ticket_card_html($view);
    }

    return $html . '</main>';
}

/**
 * The page's own rules: the QR's size, a void ticket faded, and one ticket
 * never split over two printed pages.
 *
 * @return string a <style> element
 */
function pg_event_tickets_page_style()
{
    return '<style>'
        . '.pg-ticket-qr{width:11rem;max-width:100%}.pg-ticket-qr svg{display:block;width:100%;height:auto;border-radius:.25rem}'
        . '.pg-ticket-void>div{opacity:.75}'
        . '@media print{.pg-tickets{max-width:none!important;padding:0!important}'
        . '.pg-ticket{break-inside:avoid;page-break-inside:avoid;box-shadow:none!important}}'
        . pg_rtl_paper_css('.pg-tickets p')
        . '</style>';
}
