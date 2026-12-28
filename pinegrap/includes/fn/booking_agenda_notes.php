<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The notes on the staff's day of bookings (view_bookings.php): what the
 * customer wrote and the booking widget's own fields (how many people, what
 * to bring), which the staff prepare from. The day has the room for them; a
 * week's narrow columns and the list open the booking for it.
 *
 * Loaded by the screen that needs it, not by functions.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// How many letters of the notes a card shows; Edit Booking has them whole.
define('PG_BOOKING_AGENDA_NOTES_SHOWN', 600);

/**
 * The notes of bookings already read under the viewer's scope.
 *
 * @param array $ids
 * @return string[] id => notes, those with none left out
 */
function pg_booking_agenda_notes($ids)
{
    $ids = array_filter(array_map('intval', $ids));

    if (!$ids) {
        return array();
    }

    $notes = array();

    foreach (db_items("SELECT id, notes FROM bookings WHERE id IN (" . implode(', ', $ids) . ") AND notes != ''") ?: array() as $row) {
        $notes[(int) $row['id']] = (string) $row['notes'];
    }

    return $notes;
}

/**
 * The lines of a day's card with the notes. Pure but for lang().
 *
 * @param string $notes
 * @return string HTML, '' without notes
 */
function pg_booking_agenda_notes_html($notes)
{
    $notes = trim((string) preg_replace('/\s*\R\s*/u', "\n", (string) $notes));

    if ($notes === '') {
        return '';
    }

    if (mb_strlen($notes, 'UTF-8') > PG_BOOKING_AGENDA_NOTES_SHOWN) {
        $notes = mb_substr($notes, 0, PG_BOOKING_AGENDA_NOTES_SHOWN, 'UTF-8') . '…';
    }

    return '<span class="d-block small text-break mt-4"><span class="visually-hidden">' . h(lang('Notes')) . ': </span>' . str_replace("\n", '<br>', h($notes)) . '</span>';
}
