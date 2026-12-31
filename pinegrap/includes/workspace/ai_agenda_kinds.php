<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the calendars, the bookings of the staff agenda and the
 * submitted forms an assistant proposes beside the kinds of changes.php: a
 * calendar made, renamed or deleted while empty; a booking made on a free
 * time or moved (confirmed, no-show, done, cancelled); a form submission
 * made from the answers of its text fields, or deleted. Calendar and
 * booking are kinds of ws_change_types() (joined through
 * ws_ai_content_kinds()); a submission is the kind form, whose create and
 * delete this file checks and writes. Pinegrap AI proposes one with
 * propose_change only while its application holds the kind's permissions
 * (ws_ai_store_scope_refusal()), and finds the ids with search_records
 * (record_ai_site.php), which marks them read; Claude and an application
 * propose with workspace.changes.propose. The person who asked applies it
 * with their own rights, as the calendar screens, the agenda
 * (edit_booking.php), the submitted form screens and the Site API's routes
 * (/calendars, /bookings, /forms/{id}/submissions) write it.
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
 * The permissions of the application each kind is read and written under:
 * the scopes of the Site API's calendars and bookings routes. Pure.
 *
 * @return array kind => read, write
 */
function ws_ai_agenda_scopes()
{
    return array(
        'calendar' => array('read' => 'calendars:read', 'write' => 'calendars:write'),
        'booking'  => array('read' => 'bookings:read', 'write' => 'bookings:write'),
        // ai_booking_room_kinds.php.
        'booking_room'  => array('read' => 'bookings:read', 'write' => 'bookings:write'),
        'booking_needs' => array('read' => 'bookings:read', 'write' => 'bookings:write'),
        // change_calendar_day.php.
        'calendar_day'  => array('read' => 'calendars:read', 'write' => 'calendars:write'),
    );
}

/**
 * The statuses a booking change takes: a new one confirmed or requested, a
 * booking moved as the agenda offers it. Pure.
 *
 * @return string[]
 */
function ws_ai_agenda_booking_statuses()
{
    return array('confirmed', 'requested', 'no_show', 'done', 'cancelled');
}

/**
 * The kinds this file adds to ws_change_types(), only where the site runs
 * them: calendars unless they are switched off, bookings once their tables
 * were made. A booking reaches the customer (a confirmation or a
 * cancellation is mailed), so every field of it is tier 3 and ask_always
 * keeps a channel agent of any tier from having one applied at once.
 *
 * @param bool|null $bookings whether the bookings' tables are there; null reads it
 * @return array kind => as ws_change_types() holds one
 */
function ws_ai_agenda_kinds($bookings = null)
{
    $scopes = ws_ai_agenda_scopes();
    $kinds = array();

    if (!defined('CALENDARS') || (CALENDARS === true)) {
        $kinds['calendar'] = array(
            'label'    => lang('Calendar'),
            'area'     => 'calendar',
            'right'    => 'calendars',
            'tag'      => '',
            'scope'    => $scopes['calendar']['read'],
            'table'    => 'calendars',
            'actions'  => array('create', 'update', 'delete'),
            'required' => array('name'),
            'names'    => array('name'),
            'fields'   => array(
                'name' => array('text', 100, lang(array('string' => '{var:1} Name', 'vars' => lang('Calendar'))), 'name'),
            ),
            'guide'    => 'A calendar holds events (kind calendar_event, which names its calendar_ids). Its name is unique among calendars. delete removes only an empty one: its events are deleted or moved first',
        );
        $kinds += ws_change_calendar_day_kinds();
    }

    if (($bookings === null) ? ws_ai_agenda_bookings_ready() : (bool) $bookings) {
        $kinds['booking'] = array(
            'label'      => lang('Booking'),
            'area'       => 'calendar', 'hint' => 'an appointment',
            'right'      => '',
            'tag'        => '',
            'scope'      => $scopes['booking']['read'],
            'table'      => 'bookings',
            'hangs'      => array('order' => 'order_id'),
            'actions'    => array('create', 'update', 'email'),
            'marks'      => array('email' => array('mail')),
            'required'   => array('name'),
            'names'      => array('name'),
            'fields'     => array(
                'status' => array('enum', ws_ai_agenda_booking_statuses(), lang('Status'), 'status'),
                'reason' => array('long', 500, lang('Reason'), ''),
                // A move or a hand-over (change_booking_move.php).
                'staff_id' => array('int', array(0, 2147483647), lang('Staff member'), 'staff_id'),
                'start_at' => array('datetime', 0, lang('Time'), '__start'),
                'notify'   => array('bool', 0, lang('Tell the customer'), ''),
            ),
            'create'     => array(
                'service_id' => array('int', array(1, 2147483647), (lang(array('string' => 'Service (booked)', 'if_known' => true)) ?? lang('Service')), ''),
                'name'       => array('text', 100, lang('Name'), 'name'),
                'email'      => array('text', 191, lang('E-mail address'), 'email'),
                'phone'      => array('text', 40, lang('Phone'), 'phone'),
                'notes'      => array('long', 2000, lang('Notes'), ''),
            ),
            'tier3'      => array('status', 'reason', 'staff_id', 'start_at', 'notify'),
            'ask_always' => true,
            'guide'      => 'A new one books a free time: service_id, staff_id (0 where nobody takes it), start_at in the site\'s time zone (free: read_module booking_times or GET /bookings/slots), name, an e-mail or a phone, and always status: confirmed (mails the customer) or requested. update sets status: confirmed, no_show or done (both from its start) or cancelled (reason goes to its notes; the customer is told; its unpaid deposit order is cancelled too); or, apart from a status, moves it: staff_id hands it over (name it first), start_at is its new time (whole-day service: the day alone); the customer is mailed unless notify is false. email (no fields) sends its customer its link again: say that the customer gets the e-mail, never write the address. Money back: a chain that cancels it, then refunds its order_id; without an order_id nothing was paid for it: say so, propose the cancellation alone, look for no order and ask for no number. Its customer is changed on the agenda',
        );
    }

    return $kinds + ws_ai_br_kinds($bookings);
}

/**
 * Whether the bookings' tables are there.
 *
 * @return bool
 */
function ws_ai_agenda_bookings_ready()
{
    if (!function_exists('pg_booking_ready') && file_exists(PG_FUNCTIONS_DIR . '/includes/fn/bookings.php')) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/bookings.php');
    }

    return function_exists('pg_booking_ready') && pg_booking_ready();
}

/**
 * The agenda's and the calendars' write helpers.
 */
function ws_ai_agenda_load()
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/bookings.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/booking_agenda.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/calendar_writes.php');
}

/* ---------------------------------------------------------------------------
   Pure parts
   --------------------------------------------------------------------------- */

/**
 * A start given as the site's local date and time, as a unix instant (the
 * agenda's slots are instants; the site's zone is PHP's default zone). 0
 * when it is no time, or one the clocks skip that day. Pure but for the zone.
 *
 * @param string $value Y-m-d H:i:s
 * @return int
 */
function ws_ai_agenda_start($value)
{
    $value = trim((string) $value);

    if (!preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}(:\d{2})?$/', $value)) {
        return 0;
    }

    try {
        $start = new DateTime($value, new DateTimeZone(date_default_timezone_get()));

        // PHP moves a time the clocks skip in spring to the hour after it:
        // the booking would stand at another time than the card showed.
        return ($start->format('Y-m-d H:i') === substr($value, 0, 16)) ? $start->getTimestamp() : 0;
    } catch (Exception $exception) {
        return 0;
    }
}

/**
 * Whether a booking may take this change: a new one named confirmed or requested;
 * a move one the agenda offers the booking now, a reason only with a
 * cancellation. Pure but for lang().
 *
 * @param string   $action
 * @param array    $values
 * @param string[] $moves  pg_booking_agenda_moves_now() of the booking (update)
 * @param string   $wait   why the asked move waits, '' for none (update)
 * @return string why not, or ''
 */
function ws_ai_agenda_booking_refusal($action, $values, $moves = array(), $wait = '')
{
    $status = (string) ($values['status'] ?? '');

    if ($action === 'create') {
        // Named, never assumed: a confirmed one mails the customer, and the
        // card shows only the fields the proposal holds.
        if (!in_array($status, array('confirmed', 'requested'), true)) {
            return lang('A new booking is confirmed or requested.');
        }

        if (array_key_exists('notify', (array) $values)) {
            return lang('Whether the customer is told is chosen for a move only.');
        }

        return array_key_exists('reason', (array) $values) ? lang('A reason goes with a cancellation only.') : '';
    }

    if ($status === '') {
        return lang('Choose the status the booking moves to.');
    }

    if (array_key_exists('reason', (array) $values) && ($status !== 'cancelled')) {
        return lang('A reason goes with a cancellation only.');
    }

    if (!in_array($status, (array) $moves, true)) {
        return ($wait !== '') ? (string) $wait : lang('This status cannot be chosen for the booking.');
    }

    return '';
}

/**
 * Why a booking cannot be confirmed for its customer as it stands: a
 * visitor's hold has no name or address yet, and the agenda confirms none
 * without them. Pure but for lang().
 *
 * @param array  $booking
 * @param string $status  the status it moves to
 * @return string why not, or ''
 */
function ws_ai_agenda_booking_customer_refusal($booking, $status)
{
    if ((string) $status !== 'confirmed') {
        return '';
    }

    ws_ai_agenda_load();
    $errors = pg_booking_agenda_change_errors($booking, 'confirmed', $booking['name'] ?? '', $booking['email'] ?? '', $booking['phone'] ?? '');

    return empty($errors) ? '' : (string) reset($errors);
}

/**
 * A booking as the card of a move names it: its number, service, time and
 * staff member, who may be the one a move in time leaves unsaid.
 * The customer is left out: every member of the channel reads the card.
 * Pure but for the site's date form and zone.
 *
 * @param array $row id, service, start_at, staff
 * @return string
 */
function ws_ai_agenda_booking_label_of($row)
{
    ws_ai_agenda_load();

    return implode(' · ', array_filter(array(
        '#' . (int) $row['id'],
        trim((string) ($row['service'] ?? '')),
        pg_booking_agenda_time((int) $row['start_at'], true),
        trim((string) ($row['staff'] ?? '')),
    ), 'strlen'));
}

/**
 * ws_ai_agenda_booking_label_of() of a stored booking.
 *
 * @param int $id
 * @return string '' when it is gone
 */
function ws_ai_agenda_booking_label($id)
{
    $row = db_item("SELECT b.id, b.start_at, b.staff_id, s.name AS service FROM bookings b LEFT JOIN booking_services s ON s.id = b.service_id WHERE b.id = '" . (int) $id . "'");

    if (!is_array($row)) {
        return '';
    }

    ws_ai_agenda_load();

    return ws_ai_agenda_booking_label_of($row + array('staff' => ((int) $row['staff_id'] === 0) ? lang('No staff member') : (pg_booking_agenda_staff()[(int) $row['staff_id']]['name'] ?? '')));
}

/**
 * Whether a calendar may take this change: a name on a new or renamed one,
 * not another calendar's, and a delete only of one that holds no event.
 * Pure but for lang().
 *
 * @param string    $action
 * @param array     $values
 * @param bool|null $taken  another calendar has the name; null when unknown
 * @param int|null  $events the calendar's events (delete); null when unknown
 * @return string why not, or ''
 */
function ws_ai_agenda_calendar_refusal($action, $values, $taken = false, $events = 0)
{
    if ($action === 'delete') {
        if ($events === null) {
            return lang('The calendar could not be read.');
        }

        return ((int) $events > 0) ? lang('Please delete or remove all calendar events from this calendar before deleting this calendar.') : '';
    }

    if (array_key_exists('name', (array) $values) && (trim((string) $values['name']) === '')) {
        return lang('Name is required.');
    }

    if ($taken === null) {
        return lang('The calendar could not be read.');
    }

    return $taken ? lang('The name that you entered is already in use, so please enter a different name.') : '';
}

/**
 * Whether a new submission may be made from these answers: each named field
 * is a text, a date, a time or a choice (ws_answer_fills()) with a
 * valid address where it takes one, and a completed record leaves no
 * required field empty. Fields of other kinds (a single check box, files) are
 * filled on the submitted form's screen. Pure but for lang().
 *
 * @param array $fields   the form's writable fields (pg_submitted_form_fields())
 * @param array $answers  field name => text
 * @param bool  $complete
 * @param array $files    upload field name => array(id): an answer as well
 * @return string why not, or ''
 */
function ws_ai_agenda_form_answers_refusal($fields, $answers, $complete, $files = array())
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/answer_fields.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_form_complete.php');
    $text = array();

    foreach ((array) $fields as $field) {
        if (ws_answer_fills($field) && ((string) $field['name'] !== '') && !isset($text[(string) $field['name']])) {
            $text[(string) $field['name']] = $field;
        }
    }

    foreach ((array) $answers as $name => $answer) {
        if (!isset($text[(string) $name])) {
            return lang(array('string' => '{var:1} is no field of this form that is filled here. Fill it on the submitted form\'s screen.', 'vars' => array((string) $name)));
        }

        if (((string) $text[(string) $name]['type'] === 'email address') && ((string) $answer !== '') && !filter_var((string) $answer, FILTER_VALIDATE_EMAIL)) {
            return lang(array('string' => '{var:1} takes an e-mail address.', 'vars' => (string) $name));
        }
    }

    if (!$complete) {
        return '';
    }

    foreach ((array) $fields as $field) {
        if (!empty($field['required']) && (trim((string) ($answers[(string) $field['name']] ?? '')) === '') && empty($files[(string) $field['name']]['id']) && empty($files[(string) $field['name']]['canvas'])) {
            $caption = trim((string) ($field['label'] ?? '')) !== '' ? trim((string) $field['label']) : (string) $field['name'];

            // A choice of several is answered here, so its choices are said.
            if (ws_answer_is_several($field)) {
                return lang(array('string' => '{var:1} is required.', 'vars' => $caption)) . ' ' . ws_answer_options_said($field['options']);
            }

            // Completing a stored one leaves a person's statement empty
            // (ws_change_form_left()): the way on for whoever cannot tick it.
            return lang(array('string' => '{var:1} is required.', 'vars' => $caption)) . (((string) $field['type'] === 'check box')
                ? ' ' . lang('Add the submission with complete: false first and complete it afterwards: a single box is then left empty.')
                : (((string) $field['type'] === 'file upload') ? ' ' . ws_change_form_file_road($field['name']) : ''));
        }
    }

    return '';
}

/**
 * Why a new submission may not take these rows: each Record rows field
 * answered is laid against $refuse. Pure but for $refuse.
 *
 * @param array    $fields  the form's fields: id, name
 * @param array    $answers field name => text
 * @param array    $kinds   pg_coll_field_kinds()
 * @param callable $refuse  (value, rows page id, field id, name) => why not, or ''
 * @return string why not, or ''
 */
function ws_ai_agenda_form_rows_refusal($fields, $answers, $kinds, $refuse)
{
    foreach ((array) $fields as $field) {
        $id = (int) $field['id'];
        $name = (string) $field['name'];

        if (!array_key_exists($name, (array) $answers) || !pg_coll_is_rows_field($id, $kinds)) {
            continue;
        }

        $refusal = (string) call_user_func($refuse, $answers[$name], (int) $kinds[$id]['reference_page_id'], $id, $name);

        if ($refusal !== '') {
            return $refusal;
        }
    }

    return '';
}

/* ---------------------------------------------------------------------------
   Rights and checks
   --------------------------------------------------------------------------- */

/**
 * Which staff member's bookings the person reaches: null for every one, a
 * staff id for a user who is a staff member, false for none.
 *
 * @param array $viewer
 * @return int|null|false
 */
function ws_ai_agenda_booking_scope($viewer)
{
    ws_ai_agenda_load();

    return pg_booking_agenda_user_scope(array('id' => (int) ($viewer['id'] ?? 0), 'role' => (int) ($viewer['role'] ?? 9)));
}

/**
 * ws_change_allowed() for this file's kinds: null for another kind. A new
 * calendar is made below the user role (add_calendar.php); a calendar is
 * changed by whoever it is given to; a booking by whoever reaches the
 * agenda, a staff member only their own.
 *
 * @param array  $viewer
 * @param string $type
 * @param int    $record_id
 * @return bool|null
 */
function ws_ai_agenda_allowed($viewer, $type, $record_id = 0)
{
    if ($type === 'calendar') {
        return ((int) $record_id <= 0) ? ((int) ($viewer['role'] ?? 9) < 3) : ws_change_calendar_access($viewer, (int) $record_id);
    }

    if ($type === 'booking') {
        $scope = ws_ai_agenda_booking_scope($viewer);

        if (($scope === false) || ((int) $record_id <= 0)) {
            return $scope !== false;
        }

        return (bool) db_value("SELECT id FROM bookings WHERE bookings.id = '" . (int) $record_id . "'" . pg_booking_agenda_scope_sql($scope));
    }

    return ws_ai_br_allowed($viewer, $type);
}

/**
 * The enabled services, by id.
 *
 * @return array
 */
function ws_ai_agenda_services()
{
    return array_filter(pg_booking_agenda_services(), function ($service) {
        return (int) $service['enabled'] === 1;
    });
}

/**
 * A new booking's fields as the agenda reads them.
 *
 * @param array $values
 * @return array
 */
function ws_ai_agenda_booking_fields($values)
{
    return array(
        'service_id' => (int) ($values['service_id'] ?? 0),
        'staff_id'   => (int) ($values['staff_id'] ?? 0),
        'start_at'   => ws_ai_agenda_start((string) ($values['start_at'] ?? '')),
        'name'       => (string) ($values['name'] ?? ''),
        'email'      => (string) ($values['email'] ?? ''),
        'phone'      => (string) ($values['phone'] ?? ''),
        'notes'      => (string) ($values['notes'] ?? ''),
    );
}

/**
 * Why a new booking cannot be made: the agenda's checks of its fields, and
 * its start still free. '' when it can.
 *
 * @param array $viewer
 * @param array $values
 * @return string
 */
function ws_ai_agenda_booking_create_refusal($viewer, $values)
{
    $fields = ws_ai_agenda_booking_fields($values);
    $services = ws_ai_agenda_services();
    $scope = ws_ai_agenda_booking_scope($viewer);
    $staff = pg_booking_agenda_takers($services[$fields['service_id']] ?? null, pg_booking_offered_staff(pg_booking_agenda_staff(), $scope), $scope);
    $errors = pg_booking_agenda_check($fields, $services, $staff);

    if (!empty($errors)) {
        return (string) reset($errors);
    }

    $free = pg_booking_agenda_free_slots($services[$fields['service_id']], $staff[$fields['staff_id']], date('Y-m-d', $fields['start_at']), time());

    return in_array($fields['start_at'], $free, true) ? '' : lang('This time is not free. Choose another one.');
}

/**
 * ws_change_check() for this file's kinds: asked when the change is
 * proposed and again when it is applied.
 *
 * @param array      $viewer
 * @param string     $type
 * @param string     $action
 * @param array|null $record
 * @param array      $values
 * @return string why not, or ''
 */
function ws_ai_agenda_check($viewer, $type, $action, $record, $values)
{
    $values = (array) $values;
    ws_ai_agenda_load();

    if (($action !== 'create') && !is_array($record)) {
        return lang('Record not found.');
    }

    if (ws_ai_agenda_allowed($viewer, $type, is_array($record) ? (int) $record['id'] : 0) === false) {
        return lang('Access denied.');
    }

    if ($type === 'calendar') {
        $id = is_array($record) ? (int) $record['id'] : 0;
        $taken = (($action !== 'delete') && array_key_exists('name', $values)) ? pg_calendar_name_taken(trim((string) $values['name']), $id) : false;

        return ws_ai_agenda_calendar_refusal($action, $values, $taken, ($action === 'delete') ? pg_calendar_event_count($id) : 0);
    }

    if ($type !== 'booking') {
        return '';
    }

    if ($action === 'create') {
        $refusal = ws_ai_agenda_booking_refusal('create', $values);

        return ($refusal !== '') ? $refusal : ws_ai_agenda_booking_create_refusal($viewer, $values);
    }

    if ($action === 'email') {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_booking_chain.php');

        return ws_booking_link_refusal($record);
    }

    if (ws_booking_move_asked($values) || array_key_exists('notify', $values)) {
        return ws_booking_move_check($viewer, $record, $values);
    }

    $status = (string) ($values['status'] ?? '');

    $refusal = ws_ai_agenda_booking_refusal($action, $values, pg_booking_agenda_moves_now($record, time()),
        ($status !== '') ? pg_booking_agenda_move_wait($record, $status, time()) : '');

    return ($refusal !== '') ? $refusal : ws_ai_agenda_booking_customer_refusal($record, $status);
}

/* ---------------------------------------------------------------------------
   Writers
   --------------------------------------------------------------------------- */

/**
 * A calendar made, renamed, or deleted while empty, as the calendar screens
 * and /calendars do it. The calendar pages show its name, so the stored
 * pages are made old.
 *
 * @param array      $viewer
 * @param string     $action
 * @param array|null $record
 * @param array      $values
 * @return array ok, error, id
 */
function ws_change_write_calendar($viewer, $action, $record, $values)
{
    ws_ai_agenda_load();
    $id = is_array($record) ? (int) $record['id'] : 0;

    if ($action === 'delete') {
        // Checked again here: an event may have been put on it since.
        if ((int) pg_calendar_event_count($id) !== 0) {
            return array('ok' => false, 'error' => lang('Please delete or remove all calendar events from this calendar before deleting this calendar.'), 'id' => $id);
        }

        if (!pg_calendar_delete($id)) {
            return array('ok' => false, 'error' => lang('The calendar could not be deleted.'), 'id' => $id);
        }

        ws_change_log(lang(array('string' => 'Calendar ({var:1}) was deleted in the Workspace.', 'vars' => array((string) $record['name']))));
    } else {
        $name = trim((string) ($values['name'] ?? ($record['name'] ?? '')));
        $id = pg_calendar_save($id, $name, (int) $viewer['id']);

        if ($id <= 0) {
            return array('ok' => false, 'error' => lang('The calendar could not be saved.'), 'id' => 0);
        }

        ws_change_log(($action === 'create')
            ? lang(array('string' => 'Calendar ({var:1}) was created in the Workspace.', 'vars' => array($name)))
            : lang(array('string' => 'Calendar ({var:1}) was modified in the Workspace.', 'vars' => array($name))));
    }

    if (function_exists('pg_page_cache_mark_dirty')) {
        pg_page_cache_mark_dirty();
    }

    return array('ok' => true, 'error' => '', 'id' => $id);
}

/**
 * A booking made on a free time, or moved, as the agenda does it: a new one
 * through the visitor's confirm (pg_booking_confirm()), which refuses a time
 * taken meanwhile; a move through the agenda's status write, which refuses
 * a booking changed meanwhile, then its audit line and its announcement
 * (the customer's mail). Another time or staff member goes through
 * ws_booking_move_write().
 *
 * @param array      $viewer
 * @param string     $action
 * @param array|null $record
 * @param array      $values
 * @return array ok, error, id
 */
function ws_change_write_booking($viewer, $action, $record, $values)
{
    ws_ai_agenda_load();
    $now = time();

    if ($action === 'create') {
        $fields = ws_ai_agenda_booking_fields($values);
        $services = ws_ai_agenda_services();

        if (!isset($services[$fields['service_id']])) {
            return array('ok' => false, 'error' => lang('Choose a service this staff member gives.'), 'id' => 0);
        }

        $status = ((string) ($values['status'] ?? '') === 'requested') ? 'requested' : 'confirmed';
        $written = pg_booking_confirm(array('service' => $services[$fields['service_id']]) + $fields, $status, $now, 'panel');

        if ($written['answer'] === 'taken') {
            return array('ok' => false, 'error' => lang('This time has just been taken. Choose another one.'), 'id' => 0);
        }

        if ($written['answer'] !== 'ok') {
            return array('ok' => false, 'error' => lang('The booking could not be saved.'), 'id' => 0);
        }

        require_once(PG_FUNCTIONS_DIR . '/includes/fn/booking_agenda_rooms.php');
        pg_booking_agenda_audit('create', $written['id'], array(), pg_booking_agenda_with_rooms((array) db_item("SELECT *" . pg_booking_row_took_sql() . " FROM bookings WHERE id = '" . (int) $written['id'] . "'")));

        return array('ok' => true, 'error' => '', 'id' => (int) $written['id']);
    }

    if (is_array($record) && ($action === 'email')) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_booking_chain.php');

        return ws_booking_link_write($record);
    }

    if (is_array($record) && ws_booking_move_asked($values)) {
        return ws_booking_move_write($viewer, $record, $values);
    }

    $id = is_array($record) ? (int) $record['id'] : 0;
    $status = (string) ($values['status'] ?? '');

    if (($id <= 0) || !in_array($status, pg_booking_agenda_moves_now($record, $now), true)) {
        return array('ok' => false, 'error' => lang('This status cannot be chosen for the booking.'), 'id' => $id);
    }

    $customer = pg_booking_customer($record);

    if ($status === 'cancelled') {
        $customer['notes'] = pg_booking_cancel_notes($customer['notes'], (string) ($values['reason'] ?? ''), lang('Cancelled'));
    }

    // A visitor's live hold confirmed goes through the visitor's confirm,
    // which stores the manage token and announces the booking.
    if (((string) $record['status'] === 'held') && ($status === 'confirmed')) {
        $answer = pg_booking_confirm(array('id' => $id) + $customer, $status, $now, 'panel')['answer'];
        $done = ($answer === 'ok');
        pg_booking_agenda_write_errno($answer);
    } else {
        $done = pg_booking_agenda_status_write($record, $status, $customer, $now);
    }

    if (!$done) {
        return array('ok' => false, 'error' => (pg_booking_agenda_write_errno() === 1062)
            ? lang('Another booking has this time. Move or cancel it before confirming this one.')
            : lang('The booking was changed meanwhile. Check it and save again.'), 'id' => $id);
    }

    pg_booking_agenda_audit(($status === 'cancelled') ? 'cancel' : 'update', $id, $record, (array) db_item("SELECT * FROM bookings WHERE id = '" . $id . "'"));
    pg_booking_agenda_move_announce($record, $status, $now, array('user_id' => (int) $viewer['id']));
    $order = ($status === 'cancelled') ? pg_booking_cancel_order_notice(pg_booking_cancel_order_result($id), true) : null;

    $notice = ($order === null) ? '' : $order['text'];

    return array('ok' => true, 'error' => '', 'id' => $id, 'notice' => $notice, 'kinds' => ws_change_said_kinds($notice, array('booking' => $id, 'order' => 0)));
}

/* ---------------------------------------------------------------------------
   Submitted forms: the kind form made and deleted (changes.php)
   --------------------------------------------------------------------------- */

/**
 * The submitted form helpers.
 */
function ws_ai_agenda_form_load()
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/submitted_form_writes.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/submission_customer.php');
    include_once(PG_FUNCTIONS_DIR . '/liveform.class.php');
}

/**
 * The customer a proposed submission names, under the rule of the API and the
 * box "For the customer", with the rights of the person asked. A contact
 * merged since goes on as the one that stayed, which the card shows.
 *
 * @param array $viewer
 * @param array $values
 * @param array $fields every field of the form
 * @return array customer, error: pg_submission_customer_named(); no customer
 *               and no error when none is named
 */
function ws_ai_agenda_form_customer($viewer, $values, $fields)
{
    if (!array_key_exists('contact_id', (array) $values)) {
        return array('customer' => null, 'error' => '');
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/contact_merged_into.php');
    $answers = array();

    foreach ((array) $fields as $field) {
        $answers[$field['id']] = ((array) ($values['answers'] ?? array()))[(string) $field['name']] ?? '';
    }

    return pg_submission_customer_named(
        array('id' => (int) $viewer['id'], 'role' => (int) $viewer['role'], 'manage_contacts' => !empty($viewer['contacts'])),
        pg_contact_merged_into((int) $values['contact_id']), $fields, $answers);
}

/**
 * The form a new submission names: its page, folder and name, or null.
 *
 * @param int $form_id the form's page
 * @return array|null
 */
function ws_ai_agenda_form_page($form_id)
{
    $row = db_item("SELECT page.page_id, page.page_folder, page.page_name, custom_form_pages.form_name
        FROM page LEFT JOIN custom_form_pages ON custom_form_pages.page_id = page.page_id
        WHERE page.page_id = '" . (int) $form_id . "' AND " . pg_form_page_sql('page') . " LIMIT 1");

    return is_array($row) ? $row : null;
}

/**
 * What a form goes by: its form name, else its page's; its number when it is
 * gone.
 *
 * @param int $form_id the form's page
 * @return string
 */
function ws_ai_agenda_form_name($form_id)
{
    $form = ws_ai_agenda_form_page($form_id);

    if ($form === null) {
        return '#' . (int) $form_id;
    }

    return ((string) $form['form_name'] !== '') ? (string) $form['form_name'] : pg_row_own_name((string) $form['page_name'], (int) $form_id);
}

/**
 * ws_change_check() of a submission made or deleted: the form is one the
 * person may edit the folder of, and the answers fit its text fields.
 *
 * @param array      $viewer
 * @param string     $action
 * @param array|null $record
 * @param array      $values
 * @return string why not, or ''
 */
function ws_ai_agenda_form_check($viewer, $action, $record, $values)
{
    if ($action === 'delete') {
        return is_array($record) ? '' : lang('Record not found.');
    }

    ws_ai_agenda_form_load();
    $form = ws_ai_agenda_form_page((int) ($values['form_id'] ?? 0));

    if ($form === null) {
        return lang('There is no form with that id.');
    }

    if (!pg_page_person_edit_access($form['page_id'], $form['page_folder'], (int) $viewer['id'], (int) $viewer['role'])) {
        return lang('Access denied.');
    }

    $all = (array) pg_submitted_form_fields((int) $form['page_id']);
    $fields = array_filter($all, function ($field) {
        return pg_submitted_form_field_writable($field, true);
    });
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/answer_fields.php');
    $fields = ws_answer_fields_optioned($fields, (int) $form['page_id']);

    $answers = (array) ($values['answers'] ?? array());
    $refusal = ws_ai_agenda_form_answers_refusal($fields, $answers, !array_key_exists('complete', $values) || !empty($values['complete']), (array) ($values['files'] ?? array()));

    $refusal = ($refusal !== '') ? $refusal : ws_cp_files_refusal($viewer, (int) $form['page_id'], $values['files'] ?? array());
    $refusal = ($refusal !== '') ? $refusal : ws_ai_agenda_form_customer($viewer, $values, $all)['error'];

    if ($refusal !== '') {
        return $refusal;
    }

    $options = ws_answer_options((int) $form['page_id']);

    foreach ($fields as $field) {
        $refusal = ws_answer_choice_refusal($options[(int) $field['id']] ?? null, (string) ($answers[(string) $field['name']] ?? ''), (string) $field['name'], ws_answer_is_several($field));

        if ($refusal !== '') {
            return $refusal;
        }
    }

    // A rows field takes only records no other record keeps, of a form the
    // person may edit: a new record takes over nobody's rows.
    return ws_ai_agenda_form_rows_refusal($fields, $answers, pg_coll_field_kinds((int) $form['page_id']), function ($value, $page_id, $field_id, $name) use ($viewer) {
        if (trim((string) $value) === '') {
            return '';
        }

        $folder = db_value("SELECT page_folder FROM page WHERE page_id = '" . (int) $page_id . "'");

        if (!is_numeric($folder) || !pg_page_person_edit_access($page_id, $folder, (int) $viewer['id'], (int) $viewer['role'])) {
            return lang('Access denied.');
        }

        return pg_coll_rows_outside_refusal($value, $page_id, 0, $field_id, $name);
    });
}

/**
 * A submission made from the answers of its text fields, or deleted, as
 * POST and DELETE /forms/{id}/submissions do it: the screen's checks and
 * write (pg_submitted_form_create(), no notification mail), a completed one
 * announced as a visitor's is; a delete with its files, signatures, views
 * and comment thread (pg_submitted_form_delete()).
 *
 * @param array      $viewer
 * @param string     $action
 * @param array|null $record
 * @param array      $values
 * @return array ok, error, id
 */
function ws_ai_agenda_form_write($viewer, $action, $record, $values)
{
    ws_ai_agenda_form_load();

    if ($action === 'delete') {
        $id = is_array($record) ? (int) $record['id'] : 0;

        if (($id <= 0) || (pg_submitted_form_delete($id, array('service' => true, 'user_id' => (int) $viewer['id'])) === false)) {
            return array('ok' => false, 'error' => lang('The submission could not be deleted.'), 'id' => $id);
        }

        require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_fee_delete.php');

        // Its unpaid fee order went with it; nobody asked for an e-mail.
        pg_form_fee_delete_results();
        ws_change_log(lang(array('string' => 'The submitted form ({var:1}) was deleted in the Workspace.', 'vars' => (string) $record['reference_code'])));

        return array('ok' => true, 'error' => '', 'id' => $id);
    }

    $form = ws_ai_agenda_form_page((int) ($values['form_id'] ?? 0));

    if ($form === null) {
        return array('ok' => false, 'error' => lang('There is no form with that id.'), 'id' => 0);
    }

    $form_id = (int) $form['page_id'];
    $fields = pg_submitted_form_fields($form_id);
    $complete = !array_key_exists('complete', $values) || !empty($values['complete']);
    $named = ws_ai_agenda_form_customer($viewer, $values, $fields);

    if ($named['error'] !== '') {
        return array('ok' => false, 'error' => $named['error'], 'id' => 0);
    }

    $pretty_urls = check_if_pretty_urls_are_enabled($form_id);
    $liveform = new liveform('ws_form_submission', $form_id);
    $liveform->remove_form();

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/answer_fields.php');

    foreach (ws_answer_fields_optioned($fields, $form_id) as $field) {
        if (array_key_exists((string) $field['name'], (array) ($values['answers'] ?? array()))) {
            $answer = (string) $values['answers'][(string) $field['name']];
            $liveform->assign_field_value($field['id'], (ws_answer_is_several($field) && ($answer !== '')) ? ws_answer_lines($answer) : $answer);
        }
    }

    // An assistant writes a number with the point as its decimal mark.
    foreach ((array) $fields as $i => $field) {
        $fields[$i]['number_read'] = true;
    }

    $files = ws_cp_new_files($fields, $values['files'] ?? array());
    pg_submitted_form_create_check($liveform, $fields, $form_id, $complete, true, $pretty_urls, $files);
    $errors = $liveform->field_error_texts();

    if ($errors) {
        $liveform->remove_form();

        return array('ok' => false, 'error' => strip_tags((string) current($errors)), 'id' => 0);
    }

    $created = pg_submitted_form_create($liveform, $fields, $form_id, $complete, (int) $viewer['id'], true, $pretty_urls, $files, false, $named['customer']);
    $liveform->remove_form();

    if ($created === false) {
        return array('ok' => false, 'error' => lang('The submission could not be saved.'), 'id' => 0);
    }

    // A completed record tells whoever listens, as a visitor's submission
    // does, and its texts go to the languages that translate on save.
    if ($complete) {
        pg_announce('form.submitted', array(
            'id'             => (int) $created['id'],
            'form_id'        => $form_id,
            'form_name'      => ws_ai_agenda_form_name($form_id),
            'reference_code' => $created['reference_code'],
            'contact_id'     => ($created['contact_id'] > 0) ? $created['contact_id'] : null,
            'source'         => 'workspace',
        ), pg_submission_customer_announce_options($created['contact_id']));

        if (function_exists('pg_tr_records_saved')) {
            pg_tr_records_saved($form_id, (int) $viewer['id']);
        }
    }

    ws_change_log(lang(array('string' => 'The submitted form ({var:1}) was created in the Workspace.', 'vars' => (string) $created['reference_code'])));

    return array('ok' => true, 'error' => '', 'id' => (int) $created['id']);
}

/* ---------------------------------------------------------------------------
   Reading: search_records and read_record (record_ai_site.php)
   --------------------------------------------------------------------------- */

/**
 * The kinds search_records reads of this file. Pure.
 *
 * @return array kind => label, scope
 */
function ws_ai_agenda_read_kinds()
{
    return array(
        'calendar' => array('label' => 'Calendars', 'scope' => 'calendars:read'),
        'booking'  => array('label' => 'Bookings', 'scope' => 'bookings:read'),
    ) + ws_ai_br_read_kinds();
}

/**
 * Whether the person may read a kind of this file: calendars with the
 * calendars right, bookings where the agenda is theirs.
 *
 * @param array  $viewer
 * @param string $kind
 * @return bool
 */
function ws_ai_agenda_read_right($viewer, $kind)
{
    if ($kind === 'calendar') {
        return !empty($viewer['calendars']) && (!defined('CALENDARS') || (CALENDARS === true));
    }

    // The rooms and the needs are changed by who may open Site Settings; a
    // staff member reads them with read_module.
    if (ws_ai_br_is($kind)) {
        return (ws_ai_br_kinds() !== array()) && ws_ai_br_allowed($viewer, $kind);
    }

    return ws_ai_agenda_bookings_ready() && (ws_ai_agenda_booking_scope($viewer) !== false);
}

/**
 * The calendars the person reaches, as a condition on the calendars table:
 * every one below the user role, else those given to them (the rule of
 * ws_change_calendar_access()). Pure.
 *
 * @param array $viewer
 * @return string SQL starting with AND, or ''
 */
function ws_ai_agenda_calendar_scope_sql($viewer)
{
    return ((int) ($viewer['role'] ?? 9) < 3) ? ''
        : " AND calendars.id IN (SELECT calendar_id FROM users_calendars_xref WHERE user_id = '" . (int) ($viewer['id'] ?? 0) . "')";
}

/**
 * Rows of a kind by a number (the id) or a word of the name, newest first.
 * Marking them read is the caller's (ws_ai_content_rows()).
 *
 * @param array  $viewer
 * @param string $kind
 * @param string $try
 * @param int    $id   one row by id
 * @param int    $max
 * @return array[]
 */
function ws_ai_agenda_rows($viewer, $kind, $try, $id, $max)
{
    $try = trim((string) $try);
    $like = e(escape_like($try));

    if ($kind === 'calendar') {
        $where = ($id > 0) ? "id = '" . (int) $id . "'" : (ctype_digit($try) ? "id = '" . (int) $try . "'"
            : (($try !== '') ? "name LIKE '%" . $like . "%'" : '1 = 1'));

        // Narrowed before the limit, or a user's own calendar older than the
        // newest ones would not be found.
        return (array) db_items("SELECT id, name, (SELECT COUNT(*) FROM calendar_events_calendars_xref x WHERE x.calendar_id = calendars.id) AS events" . ws_ai_changed_sql('calendars') . "
            FROM calendars WHERE " . $where . ws_ai_agenda_calendar_scope_sql($viewer) . " ORDER BY id DESC LIMIT " . (int) $max);
    }

    if (ws_ai_br_is($kind)) {
        return ws_ai_br_rows($kind, $try, (int) $id, (int) $max);
    }

    $scope = ws_ai_agenda_booking_scope($viewer);

    if ($scope === false) {
        return array();
    }

    // The customer's phone number, however it is typed and stored; seven
    // digits or more may be one, so they are not only a booking's id.
    $phone = pg_phone_search_or_sql(array('b.phone'), $try);
    $where = ($id > 0) ? "b.id = '" . (int) $id . "'" : (ctype_digit($try) ? "(b.id = '" . (int) $try . "'" . $phone . ')'
        : (($try !== '') ? "(b.name LIKE '%" . $like . "%' OR b.email LIKE '%" . $like . "%' OR b.phone LIKE '%" . $like . "%'" . $phone . ')' : '1 = 1'));
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/booking_resources.php');
    $rows = (array) db_items("SELECT b.id, b.service_id, s.name AS service, b.staff_id, b.start_at, b.end_at, b.status, b.hold_until, b.name, b.email, b.phone" . pg_booking_row_took_sql('b') . ws_ai_changed_sql('bookings', 'b') . "
        FROM bookings b LEFT JOIN booking_services s ON s.id = b.service_id
        WHERE " . $where . str_replace('bookings.', 'b.', pg_booking_agenda_scope_sql($scope)) . " ORDER BY b.id DESC LIMIT " . (int) $max);

    $staff = $rows ? pg_booking_agenda_staff() : array();
    // The rooms and devices it took, also one the customer is not told of.
    $rows = pg_booking_rows_took($rows);
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_times.php');
    $dayed = ws_ai_days_asked();

    foreach ($rows as $i => $row) {
        $rows[$i]['email'] = pg_privacy_shown_address($row['email'], 'words');
        $rows[$i]['staff'] = ((int) $row['staff_id'] === 0) ? lang('No staff member') : (string) ($staff[(int) $row['staff_id']]['name'] ?? '');
        $rows[$i]['start'] = date('Y-m-d H:i', (int) $row['start_at']);
        $rows[$i] += $dayed ? array('start_weekday' => ws_ai_day_of($rows[$i]['start'])) : array();
        $rows[$i]['moves'] = pg_booking_agenda_moves_now($row, time());
        unset($rows[$i]['start_at'], $rows[$i]['end_at'], $rows[$i]['hold_until'], $rows[$i]['resources_told']);
    }

    return $rows;
}
