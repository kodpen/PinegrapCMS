<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The "Bookings" card of Edit Contact: the contact's bookings, the ones ahead
 * first. A booking holds no contact id, so whose it is is asked of the
 * function Edit Booking names its customer card with
 * (pg_booking_agenda_contact_id()), and which ones a person sees of the
 * bookings screen's own rule (pg_booking_agenda_user_scope()).
 *
 * Loaded where it is needed (require_once), not by functions.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// The rows shown before "Show N more", and the most that are read.
define('PG_CONTACT_BOOKINGS_SHOWN', 5);
define('PG_CONTACT_BOOKINGS_READ', 200);

/**
 * The bookings that may be a contact's: with its e-mail address or one
 * merged into it (pg_contact_booking_addresses()), made with its account, or with its phone number and name alone
 * (pg_booking_ids_by_phone()), kept to what the viewer sees, the newest first.
 * A visitor's unfinished hold is no booking.
 *
 * @param int      $contact_id
 * @param array    $contact the contacts row: the name and the phone columns
 * @param int|null $scope pg_booking_agenda_user_scope()'s answer (not false)
 * @param int[]|null $user_ids the contact's accounts, when the caller read them
 * @return array bookings, one more than PG_CONTACT_BOOKINGS_READ when there are more
 */
function pg_contact_bookings_read($contact_id, $contact, $scope, $user_ids = null)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/booking_agenda.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/booking_phone_person.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/booking_resources.php');

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/contact_booking_addresses.php');

    $whose = array();

    foreach (pg_contact_booking_addresses(array((int) $contact_id))[(int) $contact_id] ?? array() as $address) {
        $whose[] = pg_email_address_sql('bookings.email', $address['email']);
    }

    if ($user_ids === null) {
        $user_ids = (array) db_values("SELECT user_id FROM user WHERE user_contact = '" . (int) $contact_id . "'");
    }

    $user_ids = array_map('intval', $user_ids);

    if ($user_ids) {
        $whose[] = 'bookings.user_id IN (' . implode(', ', $user_ids) . ')';
    }

    $phone_ids = array_map('intval', pg_booking_ids_by_phone(array($contact)));

    if ($phone_ids) {
        $whose[] = 'bookings.id IN (' . implode(', ', $phone_ids) . ')';
    }

    if (!$whose) {
        return array();
    }

    return (array) db_items(
        "SELECT bookings.id, bookings.service_id, bookings.staff_id, bookings.user_id, bookings.name, bookings.email, bookings.phone,
            bookings.start_at, bookings.end_at, bookings.status, booking_services.name AS service_name" . pg_booking_row_took_sql() . "
        FROM bookings
        LEFT JOIN booking_services ON booking_services.id = bookings.service_id
        WHERE (" . implode(' OR ', $whose) . ") AND (bookings.status <> 'held')" . pg_booking_agenda_scope_sql($scope) . "
        ORDER BY bookings.start_at DESC, bookings.id DESC
        LIMIT " . (PG_CONTACT_BOOKINGS_READ + 1));
}

/**
 * pg_booking_agenda_contact_id() of several bookings, its reads made together:
 * one for the e-mail addresses, those of pg_contact_booking_merged_ids() for
 * the addresses no contact has, one for the accounts of the bookings still
 * without a contact, and pg_booking_phone_contacts_of() for the numbers
 * of the rest.
 *
 * @param array $rows bookings: id, name, email, phone, user_id
 * @return array booking id => contact id, 0 for none
 */
function pg_contact_bookings_contact_ids(array $rows)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/contact_of_person.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/booking_phone_person.php');

    $by_address = pg_contact_of_person_rows(array_column($rows, 'email'));
    $ids = array();
    $by_account = array();
    $by_phone = array();
    $unknown = array_filter($rows, function ($row) use ($by_address) {
        return (trim((string) $row['email']) !== '') && empty($by_address[trim((string) $row['email'])]);
    });

    if ($unknown) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/contact_booking_addresses.php');

        $unknown = pg_contact_booking_merged_ids($unknown);
    }

    foreach ($rows as $key => $row) {
        $id = $unknown[$key] ?? pg_contact_of_person_pick($by_address[trim((string) $row['email'])] ?? array(), $row['name'], (int) $row['user_id']);
        $ids[(int) $row['id']] = $id;

        if (($id === 0) && ((int) $row['user_id'] > 0)) {
            $by_account[(int) $row['id']] = (int) $row['user_id'];
        } elseif (($id === 0) && (trim((string) $row['email']) === '')) {
            $by_phone[pg_phone_search_national((string) $row['phone'])][] = $row;
        }
    }

    if ($by_account) {
        $contacts = array_column((array) db_items("SELECT user_id, user_contact FROM user WHERE user_id IN (" . implode(', ', array_unique($by_account)) . ")"), 'user_contact', 'user_id');

        foreach ($by_account as $booking_id => $user_id) {
            $ids[$booking_id] = (int) ($contacts[$user_id] ?? 0);
        }
    }

    $contacts = pg_booking_phone_contacts_of(array_map(function ($bookings) {
        return (string) $bookings[0]['phone'];
    }, $by_phone));

    foreach ($by_phone as $national => $bookings) {
        // A customer's bookings carry one name.
        $picked = array();

        foreach ($bookings as $row) {
            $name = 'n' . $row['name'];

            if (!isset($picked[$name])) {
                $picked[$name] = pg_booking_phone_contact_pick($row, $contacts[$national] ?? array());
            }

            $ids[(int) $row['id']] = $picked[$name];
        }
    }

    return $ids;
}

/**
 * The bookings among these that are the contact's: several people may share
 * its address or its account. Pure.
 *
 * @param array $rows
 * @param int   $contact_id
 * @param array $contact_ids pg_contact_bookings_contact_ids()
 * @return array
 */
function pg_contact_bookings_own($rows, $contact_id, $contact_ids)
{
    return array_values(array_filter($rows, function ($row) use ($contact_id, $contact_ids) {
        return ($contact_ids[(int) $row['id']] ?? 0) === (int) $contact_id;
    }));
}

/**
 * The bookings in the order they are listed: those ahead (requested or
 * confirmed and not over), the next one first, then the others, the newest
 * first. Pure.
 *
 * @param array $rows
 * @param int   $now
 * @return array array('ahead' => rows, 'rest' => rows)
 */
function pg_contact_bookings_split($rows, $now)
{
    $ahead = array();
    $rest = array();

    foreach ($rows as $row) {
        if (in_array($row['status'], array('requested', 'confirmed'), true) && ((int) $row['end_at'] > (int) $now)) {
            $ahead[] = $row;
        } else {
            $rest[] = $row;
        }
    }

    usort($ahead, function ($a, $b) {
        return ((int) $a['start_at'] <=> (int) $b['start_at']) ?: ((int) $a['id'] <=> (int) $b['id']);
    });
    usort($rest, function ($a, $b) {
        return ((int) $b['start_at'] <=> (int) $a['start_at']) ?: ((int) $b['id'] <=> (int) $a['id']);
    });

    return array('ahead' => $ahead, 'rest' => $rest);
}

/**
 * One booking of the card: its service opens it, its state beside it, when,
 * with whom and with which room or device under it.
 *
 * @param array $row resources: the names of what it took, when it took any
 * @param array $staff pg_booking_agenda_staff()
 * @return string HTML
 */
function pg_contact_bookings_row_html($row, $staff)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/booking_agenda.php');

    $service = trim((string) $row['service_name']);
    $rooms = (string) ($row['resources'] ?? '');

    return '
                                <div class="pg-list-row"><div class="pg-list-row-main">
                                    <div class="pg-list-row-head pg-list-row-head-wrap"><a class="pg-list-row-title pg-link-body-emphasis" href="edit_booking.php?id=' . (int) $row['id'] . '">' . h(($service !== '') ? $service : '#' . (int) $row['service_id']) . '</a>' . pg_booking_agenda_badge($row['status']) . '</div>
                                    <div class="pg-list-row-text">' . h(pg_booking_agenda_range($row['start_at'], $row['end_at'], true)) . ' · ' . h(pg_booking_agenda_staff_label($staff, (int) $row['staff_id'])) . (($rooms !== '') ? ' · ' . h($rooms) : '') . '</div>
                                </div></div>';
}

/**
 * The card for these bookings.
 *
 * @param array $rows  the contact's bookings
 * @param array $staff pg_booking_agenda_staff()
 * @param int   $now
 * @param bool  $only_own the viewer sees the bookings made with them alone
 * @param bool  $more  older bookings were not read
 * @return string HTML
 */
function pg_contact_bookings_card_html($rows, $staff, $now, $only_own = false, $more = false)
{
    $split = pg_contact_bookings_split($rows, $now);
    $shown = '';
    $folded = '';
    $index = 0;

    foreach (array('ahead' => lang('Ahead'), 'rest' => lang('Past or cancelled')) as $part => $heading) {
        foreach ($split[$part] as $at => $row) {
            // With none ahead the list needs no heading.
            $html = ((($at === 0) && $split['ahead']) ? '
                                <h3 class="pg-title-status mt-3 mb-1">' . h($heading) . '</h3>' : '')
                . pg_contact_bookings_row_html($row, $staff);

            if ($index < PG_CONTACT_BOOKINGS_SHOWN) {
                $shown .= $html;
            } else {
                $folded .= $html;
            }

            $index++;
        }
    }

    if ($index === 0) {
        $shown = '
                                <p class="pg-text-meta mb-0">' . h($only_own ? lang('No booking with you.') : lang('No booking yet.')) . '</p>';
    }

    if ($more) {
        $folded .= '
                                <p class="pg-text-meta mt-3 mb-0">' . h(lang(array('string' => 'Only the newest {var:1} are listed here.', 'vars' => array(PG_CONTACT_BOOKINGS_READ))))
            . ' <a href="view_bookings.php?view=list">' . h(lang('Open the bookings screen')) . '</a></p>';
    }

    if ($folded !== '') {
        $left = max(0, $index - PG_CONTACT_BOOKINGS_SHOWN);
        $folded = '
                                <details><summary class="pg-gather-toggle">' . h(($left > 0) ? lang(array('string' => 'Show {var:1} more', 'vars' => array($left))) : lang('Show more')) . '<span class="bi bi-chevron-down" aria-hidden="true"></span></summary>' . $folded . '
                                </details>';
    }

    return '
                            <section class="pg-card p-5 mb-7" aria-labelledby="contact_bookings_title">
                                <h2 class="pg-title-section mb-1" id="contact_bookings_title">' . h(lang('Bookings')) . '</h2>
                                <p class="pg-card-sub mb-3">' . h($only_own ? lang('The bookings of this contact with you.') : lang('What this contact booked, the ones ahead first.')) . '</p>' . $shown . $folded . '
                            </section>';
}

/**
 * The card on Edit Contact: '' for a person the bookings screen does not open
 * to and on a site that never had a bookable service (pg_menu_bookings_open()).
 *
 * @param int   $contact_id
 * @param array $contact the contacts row
 * @param array $user    validate_user()'s answer
 * @param int[]|null $user_ids the contact's accounts, when the caller read them
 * @return string HTML
 */
function pg_contact_bookings_card($contact_id, $contact, $user, $user_ids = null)
{
    if (!pg_menu_bookings_open($user)) {
        return '';
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/booking_agenda.php');

    $scope = pg_booking_agenda_user_scope($user);

    // pg_menu_bookings_open() has asked it too; a refusal never reads on as
    // "every staff member".
    if ($scope === false) {
        return '';
    }

    $rows = pg_contact_bookings_read($contact_id, $contact, $scope, $user_ids);
    $more = (count($rows) > PG_CONTACT_BOOKINGS_READ);
    $rows = array_slice($rows, 0, PG_CONTACT_BOOKINGS_READ);
    $rows = pg_booking_rows_took(pg_contact_bookings_own($rows, $contact_id, pg_contact_bookings_contact_ids($rows)));

    return pg_contact_bookings_card_html($rows, pg_booking_agenda_staff(), time(), $scope !== null, $more);
}
