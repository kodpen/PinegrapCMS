<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the booking kind's move (ws_ai_agenda_kinds(),
 * ai_agenda_kinds.php): a booking moved to another day or time, handed to
 * another staff member, or both, proposed on a card and written as "Move or
 * hand over" on edit_booking.php writes it (pg_booking_move()), with the
 * rights of the person who applies the card.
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
 * Whether a booking's change is a move: it names a staff member or a start.
 * The customer's tick alone moves nothing. Pure.
 *
 * @param array $values the change's fields
 * @return bool
 */
function ws_booking_move_asked($values)
{
    return array_key_exists('staff_id', (array) $values) || array_key_exists('start_at', (array) $values);
}
