<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * "Ticket kinds" and "Bookings close" of Create and Edit Event: the products
 * an event sells in their order, the places a piece of each takes and its
 * most per date, and how long before a date's start its sale closes
 * (includes/fn/event_ticket_kinds.php). Loaded by calendar_event_form.php.
 *
 * The first kind is posted as product_id, the others as kind_product[];
 * kind_places[] and kind_max[] hold one box a row. With one plain row the
 * part reads as a single product (assets/js/pg_ticket_kinds.js).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/event_ticket_kinds.php');

/**
 * The rows of a posted or stored form: the first product, then the others,
 * each with its two boxes as typed. A row added and left without a product
 * and without a change is no row. Pure.
 *
 * @param mixed $first  product_id
 * @param mixed $others kind_product[]
 * @param mixed $places kind_places[], null for a form without the boxes
 * @param mixed $most   kind_max[]
 * @return array list of product_id, places, max_per_date (texts)
 */
function pg_calendar_event_form_kind_rows($first, $others, $places, $most)
{
    $text = function ($value) {
        return is_scalar($value) ? trim((string) $value) : '';
    };
    $products = array_merge(array($first), is_array($others) ? array_values($others) : array());
    $places = is_array($places) ? array_values($places) : array();
    $most = is_array($most) ? array_values($most) : array();
    $rows = array();

    foreach ($products as $index => $product) {
        $row = array(
            'product_id'   => $text($product),
            'places'       => $text($places[$index] ?? '1'),
            'max_per_date' => $text($most[$index] ?? ''));

        if (($index > 0) && ($row['product_id'] === '') && ($row['places'] === '1') && ($row['max_per_date'] === '')) {
            continue;
        }

        $rows[] = $row;
    }

    return $rows;
}

/**
 * The rows the form holds now.
 *
 * @param liveform $liveform
 * @return array pg_calendar_event_form_kind_rows()
 */
function pg_calendar_event_form_kinds($liveform)
{
    return pg_calendar_event_form_kind_rows(
        $liveform->get_field_value('product_id'),
        $liveform->get_field_value('kind_product'),
        $liveform->get_field_value('kind_places'),
        $liveform->get_field_value('kind_max'));
}

/**
 * Fills the form with an event's stored kinds and closing time. product_id is
 * filled by the screen, as the event has it.
 *
 * @param liveform $liveform
 * @param int      $calendar_event_id
 * @return void
 */
function pg_calendar_event_form_kinds_fill($liveform, $calendar_event_id)
{
    $kinds = pg_event_ticket_kinds($calendar_event_id);

    if (!pg_event_ticket_kinds_plain($kinds)) {
        $liveform->assign_field_value('product_id', (string) $kinds[0]['product_id']);
        $liveform->assign_field_value('kind_product', array_map('strval', array_slice(array_column($kinds, 'product_id'), 1)));
        $liveform->assign_field_value('kind_places', array_map('strval', array_column($kinds, 'places')));
        $liveform->assign_field_value('kind_max', array_map(function ($most) {
            return ($most > 0) ? (string) $most : '';
        }, array_column($kinds, 'max_per_date')));
    }

    list($number, $unit) = pg_event_sale_close_parts(pg_event_sale_close_stored($calendar_event_id));
    $liveform->assign_field_value('close_number', $number);
    $liveform->assign_field_value('close_unit', $unit);
}

/**
 * What is wrong with the rows, '' for nothing. Whether the first row has a
 * product is the screen's own check. Pure but for its words.
 *
 * @param array $rows pg_calendar_event_form_kind_rows()
 * @return string
 */
function pg_calendar_event_form_kinds_problem(array $rows)
{
    $seen = array();
    $place_taken = false;

    if (count($rows) > PG_EVENT_TICKET_KINDS_MAX) {
        return lang(array('string' => 'An event has at most {var:1} ticket kinds.', 'vars' => array(PG_EVENT_TICKET_KINDS_MAX)));
    }

    foreach ($rows as $index => $row) {
        if (($index > 0) && ($row['product_id'] === '')) {
            return lang('Choose a product for each ticket kind, or remove its row.');
        }

        if (($row['product_id'] !== '') && isset($seen[$row['product_id']])) {
            return lang('Each product can be only one ticket kind of the event.');
        }

        $seen[$row['product_id']] = true;

        foreach (array('places' => array(lang('Places per piece'), PG_EVENT_TICKET_PLACES_MAX), 'max_per_date' => array(lang('Most per date'), PG_CALENDAR_EVENT_MAX_NUMBER)) as $field => $rule) {
            if (($row[$field] !== '') && !pg_calendar_event_whole_number_ok($row[$field], 0, $rule[1])) {
                return lang(array('string' => '{var:1} must be a whole number from {var:2} to {var:3}.', 'vars' => array($rule[0], '0', (string) $rule[1])));
            }
        }

        $place_taken = $place_taken || ($row['places'] === '') || ((int) $row['places'] > 0);
    }

    return $place_taken ? '' : lang('At least one ticket kind must take a place.');
}

/**
 * Checks the rows and the closing time and marks what is wrong.
 *
 * @param liveform $liveform
 * @param int      $calendar_event_id 0 for a new event
 * @return void
 */
function pg_calendar_event_form_kinds_validate($liveform, $calendar_event_id)
{
    $rows = pg_calendar_event_form_kinds($liveform);
    $problem = pg_calendar_event_form_kinds_problem($rows);

    // With the shop off only what the event sells already stays.
    $stored = array_map('strval', array_column(((int) $calendar_event_id > 0) ? pg_event_ticket_kinds($calendar_event_id) : array(), 'product_id'));

    foreach (array_slice($rows, 1) as $row) {
        if (($problem === '') && pg_calendar_event_form_product_refused($row['product_id'], in_array($row['product_id'], $stored, true) ? $row['product_id'] : '')) {
            $problem = lang('E-commerce is not enabled on this site.');
        }
    }

    if ($problem !== '') {
        $liveform->mark_error('ticket_kinds', $problem);
    }

    if (($liveform->get_field_value('close_number') !== null)
        && (pg_event_sale_close_minutes($liveform->get_field_value('close_number'), $liveform->get_field_value('close_unit')) === null)) {
        $liveform->mark_error('close_number', lang('Bookings can close at most a year before the start. Enter a whole number, or leave it empty.'));
    }
}

/**
 * Stores the kinds and the closing time of a saved event. product_id is
 * already on the event. A form without the kinds' boxes keeps the stored
 * kinds and changes the first one's product alone.
 *
 * @param liveform $liveform
 * @param int      $calendar_event_id
 * @param array    $before            pg_calendar_event_form_kinds_stored()
 * @return bool false when the kinds could not be stored
 */
function pg_calendar_event_form_kinds_save($liveform, $calendar_event_id, array $before)
{
    $kinds = $before['kinds'];

    if (is_array($liveform->get_field_value('kind_places')) || !$kinds) {
        $kinds = array_map(function ($row) {
            return array(
                'product_id'   => (int) $row['product_id'],
                'places'       => ($row['places'] === '') ? 1 : (int) $row['places'],
                'max_per_date' => (int) $row['max_per_date']);
        }, pg_calendar_event_form_kinds($liveform));
    } else {
        $kinds[0]['product_id'] = (int) $liveform->get_field_value('product_id');
    }

    // The event sold one plain product and still does: there is no row.
    $ok = !pg_event_ticket_kinds_ready() || (pg_event_ticket_kinds_plain($before['kinds']) && pg_event_ticket_kinds_plain($kinds))
        || pg_event_ticket_kinds_save($calendar_event_id, $kinds);

    if ($liveform->get_field_value('close_number') !== null) {
        pg_event_sale_close_save($calendar_event_id, (int) pg_event_sale_close_minutes($liveform->get_field_value('close_number'), $liveform->get_field_value('close_unit')));
    }

    return $ok;
}

/**
 * An event's kinds and closing time as stored now, to compare a save with.
 *
 * @param int $calendar_event_id
 * @return array kinds (product_id, places, max_per_date), minutes
 */
function pg_calendar_event_form_kinds_stored($calendar_event_id)
{
    return array(
        'kinds' => array_map(function ($kind) {
            return array('product_id' => $kind['product_id'], 'places' => $kind['places'], 'max_per_date' => $kind['max_per_date']);
        }, pg_event_ticket_kinds($calendar_event_id)),
        'minutes' => pg_event_sale_close_stored($calendar_event_id));
}

/**
 * One row of the table: grip, product, places a piece takes, most per date
 * and Remove.
 *
 * @param string $product_field the product's picker or select
 * @param array  $row           places, max_per_date
 * @param string $id            the end of the boxes' ids
 * @return string
 */
function pg_calendar_event_form_kind_row_html($product_field, array $row, $id)
{
    $move = h(lang('Move this ticket kind'));
    $remove = h(lang('Remove this ticket kind'));
    $box = function ($name, $label, $value, $placeholder) use ($id) {
        return '<label class="pg-field-label" for="' . $name . '_' . $id . '">' . h($label) . '</label>'
            . '<input type="text" class="form-control text-end" id="' . $name . '_' . $id . '" name="' . $name . '[]" value="' . h($value) . '" placeholder="' . h($placeholder) . '" maxlength="9" inputmode="numeric" autocomplete="off">';
    };

    return '<tr class="pg-order-row">'
        . '<td class="pg-tk-more"><button type="button" class="pg-icon-button pg-icon-button-sm pg-order-move" aria-label="' . $move . '" title="' . $move . '" aria-describedby="pg_order_hint"><i class="bi bi-grip-vertical" aria-hidden="true"></i></button><input type="hidden" data-kind-order></td>'
        . '<td class="pg-tk-product"><label class="pg-field-label" for="' . (($id === '0') ? 'product_id' : 'kind_product_' . $id) . '">' . h(lang('Reservation Product')) . '</label>' . $product_field . '</td>'
        . '<td class="pg-tk-more pg-tk-number">' . $box('kind_places', lang('Places per piece'), $row['places'], '1') . '</td>'
        . '<td class="pg-tk-more pg-tk-number">' . $box('kind_max', lang('Most per date'), $row['max_per_date'], lang('No limit')) . '</td>'
        . '<td class="pg-tk-more"><button type="button" class="pg-icon-button pg-icon-button-sm" data-kind-remove aria-label="' . $remove . '" title="' . $remove . '"><i class="bi bi-trash3" aria-hidden="true"></i></button></td>'
        . '</tr>';
}

/**
 * The part "Ticket kinds" of the reservations card, in the place of the
 * single product. Before the kinds' table is there it is the product alone.
 *
 * @param liveform   $liveform
 * @param array      $user
 * @param string     $stored     the stored event's product, '' for none
 * @param int|string $product_id the product the select lists though it is binned
 * @param int        $calendar_event_id
 * @return string
 */
function pg_calendar_event_form_kinds_html($liveform, $user, $stored, $product_id, $calendar_event_id)
{
    if (!pg_event_ticket_kinds_ready()) {
        return '<label for="product_id" class="form-label">' . lang('Reservation Product') . '</label>'
            . pg_calendar_event_form_product_field($liveform, $user, $stored, $product_id);
    }

    $rows = pg_calendar_event_form_kinds($liveform);
    $kept = array_map('strval', array_column(((int) $calendar_event_id > 0) ? pg_event_ticket_kinds($calendar_event_id) : array(), 'product_id'));
    $single = (count($rows) === 1) && in_array($rows[0]['places'], array('', '1'), true) && in_array($rows[0]['max_per_date'], array('', '0'), true);
    $body = '';

    foreach ($rows as $index => $row) {
        $field = ($index === 0)
            ? pg_calendar_event_form_product_field($liveform, $user, $stored, $product_id)
            : pg_calendar_event_form_product_field($liveform, $user, in_array($row['product_id'], $kept, true) ? $row['product_id'] : '', $row['product_id'],
                array('name' => 'kind_product[]', 'id' => 'kind_product_' . $index, 'value' => $row['product_id']));
        $body .= pg_calendar_event_form_kind_row_html($field, $row, (string) $index);
    }

    $empty = pg_calendar_event_form_kind_row_html(
        pg_calendar_event_form_product_field($liveform, $user, '', 0, array('name' => 'kind_product[]', 'id' => 'kind_product___row__', 'value' => '')),
        array('places' => '1', 'max_per_date' => ''), '__row__');
    $script = function ($file) {
        return '<script src="' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/assets/' . $file . '?v=' . @filemtime(PG_FUNCTIONS_DIR . '/assets/' . $file) . '"></script>';
    };
    $feedback = $liveform->field_feedback('ticket_kinds', 'ticket_kinds-feedback');

    return '<div class="pg-tk' . ($single ? ' is-single' : '') . '" id="ticket_kinds" role="group" aria-labelledby="ticket_kinds_title"' . (($feedback !== '') ? ' aria-describedby="ticket_kinds-feedback"' : '') . ' data-most="' . PG_EVENT_TICKET_KINDS_MAX . '">
                                                                <h3 class="pg-group-label pg-tk-more" id="ticket_kinds_title">' . lang('Ticket kinds') . '</h3>
                                                                <span class="visually-hidden" id="pg_order_hint">' . h(lang('Use the arrow keys to change the order.')) . '</span>
                                                                <table class="table mb-0 pg-tk-table">
                                                                    <thead class="pg-tk-more"><tr>
                                                                        <th scope="col"><span class="visually-hidden">' . h(lang('Order')) . '</span></th>
                                                                        <th scope="col">' . h(lang('Product')) . '</th>
                                                                        <th scope="col" class="text-end">' . h(lang('Places per piece')) . '</th>
                                                                        <th scope="col" class="text-end">' . h(lang('Most per date')) . '</th>
                                                                        <th scope="col"><span class="visually-hidden">' . h(lang('Remove')) . '</span></th>
                                                                    </tr></thead>
                                                                    <tbody>' . $body . '</tbody>
                                                                </table>
                                                                ' . $feedback . '
                                                                <button type="button" class="pg-button pg-button-quiet pg-button-sm mt-3" data-kind-add><i class="bi bi-plus-lg" aria-hidden="true"></i>' . lang('Add kind') . '</button>
                                                                <div class="form-text pg-tk-more" data-kind-places data-limited="' . h(lang('Places on each date: {n}. All kinds share them; a piece with 0 places is sold only with another ticket.')) . '" data-open="' . h(lang('The number of places is not limited. A piece with 0 places is sold only with another ticket.')) . '"></div>
                                                                <template data-kind-row>' . $empty . '</template>
                                                            </div>'
        . $script('lib/sortablejs/Sortable.min.js') . $script('js/pg_order_list.js') . $script('js/pg_ticket_kinds.js')
        . '<script>pgTicketKinds.start(document.getElementById("ticket_kinds"), ' . json_encode(array('position' => lang('Position {position} of {total}')), JSON_HEX_TAG | JSON_HEX_AMP) . ');</script>';
}

/**
 * The row "Bookings close" beside the reservation switches; '' before its
 * column is there.
 *
 * @param liveform $liveform
 * @return string
 */
function pg_calendar_event_form_close_html($liveform)
{
    if (!pg_schema_has('calendar_events', 'reservations_close_minutes')) {
        return '';
    }

    $unit = $liveform->get_field_value('close_unit');
    $options = '';

    foreach (array('minutes' => lang('minutes'), 'hours' => lang('hours'), 'days' => lang('days')) as $value => $label) {
        $options .= '<option value="' . $value . '"' . (($unit === $value) ? ' selected' : '') . '>' . h($label) . '</option>';
    }

    $number = $liveform->get_field_value('close_number');
    $feedback = $liveform->field_feedback('close_number', 'close_number-feedback');

    return '
                                                        <div class="col-12 my-3">
                                                            <label class="form-label" for="close_number">' . lang('Bookings close') . '</label>
                                                            <div class="pg-tk-close">
                                                                <input type="text" class="form-control text-end" id="close_number" name="close_number" value="' . h(is_scalar($number) ? (string) $number : '') . '" maxlength="6" inputmode="numeric" autocomplete="off" aria-describedby="close_number-help' . (($feedback !== '') ? ' close_number-feedback" aria-invalid="true' : '') . '">
                                                                <select class="form-control" id="close_unit" name="close_unit" aria-label="' . h(lang('Unit')) . '">' . $options . '</select>
                                                                <span>' . lang('before the start') . '</span>
                                                            </div>' . $feedback . '
                                                            <div class="form-text" id="close_number-help">' . lang('Leave it empty to take reservations until the event ends.') . '</div>
                                                        </div>';
}
