<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the rooms and devices of bookings, and what a service needs of
 * them, as an assistant proposes them: the kinds booking_room and
 * booking_needs of ws_change_types(), joined through ws_ai_agenda_kinds(), so
 * Pinegrap AI proposes one with propose_change and an application (Claude)
 * with workspace.changes.propose.
 *
 * A change is checked by the functions of the Site API's routes
 * (includes/api/resources/booking_rooms.php), whose checks and writes are
 * those of Site Settings, Bookings, so all of them refuse and store the same.
 * Both decide which times the site offers from then on: a person is asked
 * every time (ask_always, every field tier 3). A room is switched off, never
 * deleted.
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
 * The kinds, once the upgrade made the tables. A column starting with "__" is
 * read by ws_ai_br_record().
 *
 * @param bool|null $ready null reads it
 * @return array kind => as ws_change_types() holds one
 */
function ws_ai_br_kinds($ready = null)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/booking_resources.php');

    if (($ready === null) ? !pg_booking_resources_ready() : !$ready) {
        return array();
    }

    return array(
        'booking_room' => array(
            'label'      => lang('Room or device'),
            'area'       => 'calendar', 'hint' => 'or device',
            'right'      => '',
            'tag'        => '',
            'scope'      => 'bookings:read',
            // Read by ws_ai_br_record(), as booking_resources.php alone names its tables.
            'table'      => '',
            'actions'    => array('create', 'update'),
            'required'   => array('name'),
            'names'      => array('name'),
            'fields'     => array(
                'name'            => array('text', 100, lang('Name'), 'name'),
                'enabled'         => array('bool', 0, lang('Can be booked'), 'enabled'),
                'customer_sees'   => array('bool', 0, lang('Name it to the customer'), 'customer_sees'),
                'position'        => array('int', array(1, 65535), lang('Place in the list'), '__position'),
                'days_out_of_use' => array('lines', array(1000, 60), lang('Days out of use'), '__days'),
                // Turned into days_out_of_use before anything is kept (ws_ai_br_sent()).
                'closed_hours'    => array('lines', array(1000, 60), lang('Closed hours'), ''),
            ),
            'tier3'      => array('name', 'enabled', 'customer_sees', 'position', 'days_out_of_use', 'closed_hours'),
            'ask_always' => true,
            'guide'      => 'A room or device bookings take (read_module booking_rooms, or GET /bookings/resources). A new one is on and named to the customer unless said otherwise. It is never deleted: enabled false takes it out of use. position is its place from 1; of a need the first free one is taken. To close it for some hours (maintenance, 09:00-12:00) give closed_hours, a line each: "2027-03-02 09:00-12:00", "2027-03-02 to 2027-03-05 20:00-24:00", or the day alone to close it whole; the site keeps the rest open and the other days as they are, so never turn the hours round yourself. days_out_of_use is the whole list, a line each: "2027-03-02" closed all day, "2027-03-02 to 2027-03-05", or "2027-03-02 open 09:00-12:00" closed but for those hours; an empty list for none. Which service needs it is kind booking_needs',
        ),
        'booking_needs' => array(
            'label'      => lang('What a service needs'),
            'area'       => 'calendar', 'hint' => 'rooms a service takes',
            'right'      => '',
            'tag'        => '',
            'scope'      => 'bookings:read',
            'table'      => 'booking_services',
            'actions'    => array('update'),
            'names'      => array('name'),
            'fields'     => array(
                'needs' => array('lines', array(100, 1000), lang('Needs'), '__needs'),
            ),
            'tier3'      => array('needs'),
            'ask_always' => true,
            'guide'      => 'id is the service\'s (read_module booking_services, or GET /bookings/services). needs is the whole list, a line for each need, with the ids of the rooms or devices of which one is enough: "1 or 2" is one of the two, a second line "3" is needed as well; an empty list for none. A booking already made keeps what it took',
        ),
    );
}

/**
 * Whether a kind is one of this file.
 *
 * @param string $type
 * @return bool
 */
function ws_ai_br_is($type)
{
    return in_array((string) $type, array('booking_room', 'booking_needs'), true);
}

/**
 * The functions of the Site API's routes this file calls.
 *
 * @return void
 */
function ws_ai_br_load()
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_kind_files.php');
    ws_ai_agenda_load();
    ws_report_ai_api_load();
    require_once(PG_FUNCTIONS_DIR . '/includes/api/resources/booking_rooms.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/booking_resource_settings.php');
}

/**
 * The rules of a room's days alone, without the rest of the API.
 *
 * @return void
 */
function ws_ai_br_rules_load()
{
    // The routes' file opens only behind the API's own gate.
    if (!defined('PG_API_ENTRY') && !defined('PG_API_PANEL')) {
        define('PG_API_PANEL', true);
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/bookings.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/api/resources/booking_rooms.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/booking_resource_settings.php');
}

/**
 * The days out of use from today on as lines, each read back by
 * ws_ai_br_days(). Pure.
 *
 * @param mixed  $exceptions a room's exceptions
 * @param string $today      'YYYY-MM-DD'
 * @return string[]
 */
function ws_ai_br_day_lines($exceptions, $today)
{
    return array_map(function ($row) {
        // A time box shows the end of the day as 00:00.
        return $row['from'] . (($row['to'] !== '') ? ' to ' . $row['to'] : '')
            . (($row['open'] !== '') ? ' open ' . $row['open'] . '-' . (($row['close'] === '00:00') ? '24:00' : $row['close']) : '');
    }, pg_booking_settings_exception_rows($exceptions, $today));
}

/**
 * The lines a change kept of a room's days, without the days gone by since:
 * the room's own lines start at today (ws_ai_br_day_lines()), so a card
 * applied on a later day is compared by the days both still hold. Pure.
 *
 * @param mixed  $lines as the change keeps them
 * @param string $today 'YYYY-MM-DD'
 * @return mixed the lines as they are when one reads as no day
 */
function ws_ai_br_days_since($lines, $today)
{
    if (!is_array($lines)) {
        return $lines;
    }

    ws_ai_br_rules_load();
    $rows = api_booking_room_day_rows(ws_ai_br_days($lines));
    $read = pg_booking_settings_exceptions_from_rows($rows['x_from'], $rows['x_to'], $rows['x_open'], $rows['x_close'], $today);

    return ($read['bad'] || $read['long']) ? $lines : ws_ai_br_day_lines($read['exceptions'], $today);
}

/**
 * Lines of days as the route takes them. A line that reads as none is given
 * as it is, for the route's check to refuse; so is one that says "closed"
 * where open hours are read, and the other way round. Pure.
 *
 * @param mixed  $lines
 * @param string $hours open_hours (days_out_of_use) or hours (closed_hours)
 * @return array[] day, last_day, $hours
 */
function ws_ai_br_days($lines, $hours = 'open_hours')
{
    $word = ($hours === 'open_hours') ? 'open' : 'closed';

    return array_map(function ($line) use ($hours, $word) {
        if (!preg_match('/^(\S+)(?:\s+(?:to|-|–)\s+(\d{4}-\d\d-\d\d))?(?:\s+(?:' . $word . '\s+)?(\d\d?:\d\d)\s*[-–]\s*(\d\d?:\d\d))?$/iu', trim((string) $line), $match)) {
            return array('day' => (string) $line);
        }

        return array('day' => $match[1], 'last_day' => $match[2] ?? '')
            + (isset($match[3]) ? array($hours => array(array('from' => $match[3], 'until' => $match[4]))) : array());
    }, array_values((array) $lines));
}

/**
 * The fields of a room as they are kept: closed_hours taken out of the days
 * the room has, or of the list sent beside it, so the card, its check against
 * the stored room and an Undo know days_out_of_use alone. Hours there that do
 * not say they are the open ones are refused: whoever closes a room for some
 * hours writes those. A value of another shape stays, for the field's own
 * check to refuse.
 *
 * @param array|null $record null for a new room
 * @param array      $fields as sent
 * @param string     $today  'YYYY-MM-DD'
 * @return array fields, error
 */
function ws_ai_br_sent($record, $fields, $today)
{
    ws_ai_br_rules_load();
    $lines = array();

    foreach (array('days_out_of_use', 'closed_hours') as $name) {
        $lines[$name] = array_key_exists($name, $fields) ? ws_change_value(array('lines', array(1000, 60)), $fields[$name]) : array();

        if ($lines[$name] === null) {
            return array('fields' => $fields, 'error' => '');
        }
    }

    foreach ($lines['days_out_of_use'] as $line) {
        if (preg_match('/\d:\d\d/', $line) && !preg_match('/\sopen\s/i', $line)) {
            return array('fields' => $fields, 'error' => api_booking_room_which_hours_text());
        }
    }

    if (!array_key_exists('closed_hours', $fields)) {
        return array('fields' => $fields, 'error' => '');
    }

    $kept = array_key_exists('days_out_of_use', $fields) ? $lines['days_out_of_use'] : (array) ($record['__days'] ?? array());
    $rows = api_booking_room_day_rows(ws_ai_br_days($kept));
    $read = pg_booking_settings_exceptions_from_rows($rows['x_from'], $rows['x_to'], $rows['x_open'], $rows['x_close'], $today);
    $left = ($read['bad'] || $read['long'])
        ? array('error' => $read['bad'] ? 'days' : 'long')
        : api_booking_room_closed_out($read['exceptions'], ws_ai_br_days($lines['closed_hours'], 'hours'), $today);

    if ($left['error'] !== '') {
        return array('fields' => $fields, 'error' => pg_booking_resource_refusal_text($left['error']));
    }

    unset($fields['closed_hours']);
    $fields['days_out_of_use'] = ws_ai_br_day_lines($left['exceptions'], $today);

    return array('fields' => $fields, 'error' => '');
}

/**
 * A day with its month as a word, in the site's order of day and month.
 *
 * @param string      $day         'YYYY-MM-DD'
 * @param string|null $date_format 'day_month' or 'month_day'; DATE_FORMAT when null
 * @return string the text itself when it is no day
 */
function ws_ai_br_day_text($day, $date_format = null)
{
    if (!pg_booking_date_valid($day)) {
        return (string) $day;
    }

    $time = strtotime($day . ' 12:00:00');
    $date_format = $date_format ?? (defined('DATE_FORMAT') ? DATE_FORMAT : 'month_day');

    return ($date_format !== 'month_day')
        ? pg_date_day_month($time, true)
        : get_month_name_from_number(date('m', $time)) . date(' j, Y', $time);
}

/**
 * Days out of use in words: "5 January 2027: open only 09:00-12:00", a day
 * with several hours once, the days parted by a semicolon.
 *
 * @param mixed       $lines
 * @param string|null $date_format as ws_ai_br_day_text()
 * @param string|null $time_format 'twenty_four_hours' or 'twelve_hours'; TIME_FORMAT when null
 * @return string
 */
function ws_ai_br_days_text($lines, $date_format = null, $time_format = null)
{
    $days = array();
    $code = pg_time_format_code($time_format);
    $clock = function ($time) use ($code) {
        $minutes = pg_booking_minutes($time);

        $said = ($minutes === null) ? (string) $time : gmdate($code, $minutes * 60);

        // The end of the day stays 24:00 on the 24-hour clock.
        return (($minutes === 1440) && ($said === '00:00')) ? '24:00' : $said;
    };

    foreach (ws_ai_br_days($lines) as $item) {
        $day = ws_ai_br_day_text($item['day'], $date_format) . ((($item['last_day'] ?? '') !== '') ? ' – ' . ws_ai_br_day_text($item['last_day'], $date_format) : '');
        $days[$day] = $days[$day] ?? array();

        foreach ($item['open_hours'] ?? array() as $range) {
            $days[$day][] = $clock($range['from']) . '-' . $clock($range['until']);
        }
    }

    $out = array();

    foreach ($days as $day => $hours) {
        $last = array_pop($hours);
        $said = $hours ? lang(array('string' => '{var:1} and {var:2}', 'vars' => array(implode(', ', $hours), $last))) : $last;
        $out[] = ($last === null)
            ? lang(array('string' => '{var:1}: closed all day', 'vars' => (string) $day))
            : lang(array('string' => '{var:1}: open only {var:2}', 'vars' => array((string) $day, $said)));
    }

    return implode('; ', $out);
}

/**
 * A service's needs as lines, "1 or 2", each read back by ws_ai_br_needs().
 * Pure.
 *
 * @param array $needs groups => resource ids
 * @return string[]
 */
function ws_ai_br_need_lines($needs)
{
    return array_values(array_map(function ($ids) {
        return implode(' or ', $ids);
    }, (array) $needs));
}

/**
 * Lines of needs as the route takes them; a word that is no id goes along,
 * for the route's check to refuse. Pure.
 *
 * @param mixed $lines
 * @return array[] resource_ids
 */
function ws_ai_br_needs($lines)
{
    return array_map(function ($line) {
        return array('resource_ids' => array_map(function ($id) {
            return ltrim(trim($id), '#');
        }, preg_split('/\s+or\s+|[\/|]/i', trim((string) $line))));
    }, array_values((array) $lines));
}

/**
 * The record a change is laid against: a room with its place and its days,
 * or a service with its needs.
 *
 * @param string $type
 * @param int    $id
 * @return array|null
 */
function ws_ai_br_record($type, $id)
{
    ws_ai_br_load();

    if ($type === 'booking_needs') {
        $service = pg_booking_agenda_services()[(int) $id] ?? null;

        return is_array($service) ? array('id' => (int) $id, '__needs' => ws_ai_br_need_lines(pg_booking_service_needs(array((int) $id))[(int) $id] ?? array())) + $service : null;
    }

    foreach (pg_booking_resources() as $index => $room) {
        if ((int) $room['id'] === (int) $id) {
            return array('id' => (int) $id, '__position' => $index + 1, '__days' => ws_ai_br_day_lines($room['exceptions'], date('Y-m-d'))) + $room;
        }
    }

    return null;
}

/**
 * ws_change_allowed() for this file's kinds: who may open Site Settings, as
 * for the routes; null for another kind.
 *
 * @param array  $viewer
 * @param string $type
 * @return bool|null
 */
function ws_ai_br_allowed($viewer, $type)
{
    return ws_ai_br_is($type) ? ((int) ($viewer['role'] ?? 9) < 3) : null;
}

/**
 * A change checked with the route's own check, whose refusal is caught.
 *
 * @param string     $type
 * @param array|null $record null for a new room
 * @param array      $values
 * @return array value (what the route would write), error
 */
function ws_ai_br_prepare($type, $record, $values)
{
    ws_ai_br_load();
    $id = is_array($record) ? (int) $record['id'] : 0;

    if (isset($values['days_out_of_use'])) {
        $values['days_out_of_use'] = ws_ai_br_days($values['days_out_of_use']);
    }

    return ws_ai_setting_call(function () use ($type, $id, $values) {
        return ($type === 'booking_needs')
            ? api_booking_needs_prepare(ws_ai_br_needs($values['needs'] ?? array()), $id, pg_booking_agenda_services())
            : api_booking_room_prepare($values, $id, pg_booking_resources(), date('Y-m-d'));
    });
}

/**
 * ws_change_check() for this file's kinds: asked when the change is proposed
 * and again when it is applied.
 *
 * @param array      $viewer
 * @param string     $type
 * @param string     $action
 * @param array|null $record
 * @param array      $values
 * @return string why not, or ''
 */
function ws_ai_br_check($viewer, $type, $action, $record, $values)
{
    if (ws_ai_br_allowed($viewer, $type) !== true) {
        return lang('Access denied.');
    }

    if (($action !== 'create') && !is_array($record)) {
        return lang('Record not found.');
    }

    return ws_ai_br_prepare($type, ($action === 'create') ? null : $record, (array) $values)['error'];
}

/**
 * The rooms of a need by their names on the card, days out of use in words;
 * null for the rest (ws_change_show()).
 *
 * @param string $type
 * @param string $name
 * @param mixed  $value
 * @return string|null
 */
function ws_ai_br_show($type, $name, $value)
{
    if (!ws_ai_br_is($type) || !in_array($name, array('needs', 'days_out_of_use'), true) || !array_filter((array) $value, 'strlen')) {
        return null;
    }

    if ($name === 'days_out_of_use') {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/bookings.php');

        return ws_ai_br_days_text($value);
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/booking_resources.php');
    $names = array_column(pg_booking_resources(), 'name', 'id');

    return implode(' + ', array_map(function ($need) use ($names) {
        return implode(' ' . lang('or') . ' ', array_map(function ($id) use ($names) {
            return (string) ($names[(int) $id] ?? '#' . $id);
        }, $need['resource_ids']));
    }, ws_ai_br_needs($value)));
}

/**
 * What the change of a room or device leaves standing where it can no longer
 * be used, as Site Settings says it after its save; '' for a new one, a
 * refused change, or when nothing is booked there.
 *
 * @param array|null $record ws_ai_br_record()
 * @param array      $values
 * @return string
 */
function ws_ai_br_left($record, $values)
{
    if (!is_array($record)) {
        return '';
    }

    $prepared = ws_ai_br_prepare('booking_room', $record, (array) $values);

    return ($prepared['error'] === '') ? implode(' ', api_booking_room_left($prepared['value'], pg_booking_resources(), time())) : '';
}

/**
 * Writes a change after its check, as the route does.
 *
 * @param array      $viewer
 * @param string     $type
 * @param string     $action
 * @param array|null $record
 * @param array      $values
 * @return array ok, error, id
 */
function ws_ai_br_write($viewer, $type, $action, $record, $values)
{
    $id = is_array($record) ? (int) $record['id'] : 0;
    $refusal = ws_ai_br_check($viewer, $type, $action, $record, $values);

    if ($refusal !== '') {
        return array('ok' => false, 'error' => $refusal, 'id' => $id);
    }

    $prepared = ws_ai_br_prepare($type, ($action === 'create') ? null : $record, (array) $values);

    if ($prepared['error'] !== '') {
        return array('ok' => false, 'error' => $prepared['error'], 'id' => $id);
    }

    if ($type === 'booking_needs') {
        if (($prepared['value']['needs'] !== null) && !pg_booking_needs_save($id, $prepared['value']['needs'])) {
            return array('ok' => false, 'error' => lang('What the service needs could not be saved.'), 'id' => $id);
        }

        ws_change_log(lang(array('string' => 'What the service ({var:1}) needs was changed.', 'vars' => array((string) $record['name']))));

        return array('ok' => true, 'error' => '', 'id' => $id);
    }

    $left = ($action === 'create') ? '' : ws_ai_br_left($record, $values);
    $saved = api_booking_room_save($prepared['value'], time());

    if ($saved <= 0) {
        return array('ok' => false, 'error' => lang('The room or device could not be saved.'), 'id' => $id);
    }

    ws_change_log(lang(array('string' => ($action === 'create') ? 'Room or device ({var:1}) was created.' : 'Room or device ({var:1}) was changed.',
        'vars' => array((string) ($values['name'] ?? ($record['name'] ?? ''))))));

    return array('ok' => true, 'error' => '', 'id' => $saved) + (($left !== '') ? ws_change_said_told(array(array(array('booking' => 0), array($left)))) : array());
}

// The writers ws_change_write() calls by the kind's name; both are
// ws_ai_br_write() ($viewer, $action, $record, $values => ok, error, id).

function ws_change_write_booking_room($viewer, $action, $record, $values)
{
    return ws_ai_br_write($viewer, 'booking_room', $action, $record, $values);
}

function ws_change_write_booking_needs($viewer, $action, $record, $values)
{
    return ws_ai_br_write($viewer, 'booking_needs', $action, $record, $values);
}

/**
 * The kinds search_records reads of this file. Pure.
 *
 * @return array kind => label, scope
 */
function ws_ai_br_read_kinds()
{
    return array(
        'booking_room'  => array('label' => 'Rooms and devices of bookings', 'scope' => 'bookings:read'),
        'booking_needs' => array('label' => 'Bookable services with the rooms and devices each needs', 'scope' => 'bookings:read'),
    );
}

/**
 * Rooms, or services with their needs, by a number (the id) or a word of the
 * name, in the list's order. Marking them read is the caller's.
 *
 * @param string $kind
 * @param string $try
 * @param int    $id   one row by id
 * @param int    $max
 * @return array[]
 */
function ws_ai_br_rows($kind, $try, $id, $max)
{
    ws_ai_br_load();
    $try = trim((string) $try);
    $out = array();

    foreach (($kind === 'booking_room') ? pg_booking_resources() : pg_booking_agenda_services() as $row) {
        $own = (int) $row['id'];

        if (($id > 0) ? ($own !== (int) $id) : (($try !== '') && ((string) $own !== $try) && (mb_stripos((string) $row['name'], $try) === false))) {
            continue;
        }

        $record = ws_ai_br_record($kind, $own);
        $out[] = ($kind === 'booking_room')
            ? array('id' => $own, 'name' => (string) $row['name'], 'enabled' => ((int) $row['enabled'] === 1), 'customer_sees' => ((int) $row['customer_sees'] === 1),
                'position' => $record['__position'], 'days_out_of_use' => $record['__days'])
            : array('id' => $own, 'name' => (string) $row['name'], 'enabled' => ((int) $row['enabled'] === 1), 'needs' => $record['__needs'],
                'needs_by_name' => (string) ws_ai_br_show('booking_needs', 'needs', $record['__needs']));

        if (count($out) >= (int) $max) {
            break;
        }
    }

    return $out;
}
