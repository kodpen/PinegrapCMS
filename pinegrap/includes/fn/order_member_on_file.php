<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The member an order did not renew though they are on file: the membership
 * went to another contact, usually the one the checkout made for a buyer who
 * did not sign in. View Order says so to staff who may open the contact on
 * file. Nothing is given to it: several members can share one address.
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

require_once(PG_FUNCTIONS_DIR . '/includes/fn/contact_of_person.php');

/**
 * The contacts with a member number of their own and the order's name, among
 * those of its address. A contact with the number of the order's own contact
 * is renewed together with it. Pure.
 *
 * @param array[] $contacts   id, first_name, last_name, member_id
 * @param string  $name       the order's billing name
 * @param int     $contact_id the contact the membership went to
 * @param string  $member_id  its member number
 * @return array[] the rows, re-indexed
 */
function pg_order_member_on_file_pick(array $contacts, $name, $contact_id, $member_id)
{
    $key = function ($number) {
        return mb_strtolower(trim((string) $number), 'UTF-8');
    };

    return array_values(array_filter($contacts, function ($contact) use ($name, $contact_id, $member_id, $key) {
        return ((int) $contact['id'] !== (int) $contact_id)
            && !in_array($key($contact['member_id']), array('', $key($member_id)), true)
            && pg_person_name_same($name, $contact['first_name'] . ' ' . $contact['last_name']);
    }));
}

/**
 * The address a membership's order is compared by: the one it was placed
 * with, and for a counter sale, which keeps none, its customer's own. Pure.
 *
 * @param string|null $billing the order's billing address
 * @param string|null $contact the address of the contact the membership went to
 * @return string '' when there is none
 */
function pg_order_member_on_file_address($billing, $contact)
{
    foreach (array($billing, $contact) as $address) {
        $address = trim((string) $address);

        if (strpos($address, '@') !== false) {
            return $address;
        }
    }

    return '';
}

/**
 * The contacts on file an order's membership could have been meant for: the
 * order stands and holds membership days, the contact they went to still has
 * its number, and another contact has the order's address
 * (pg_order_member_on_file_address()), its name and a member number of its
 * own. Only contacts the user may open.
 *
 * @param int   $order_id
 * @param array $user
 * @return array[] rows of id, first_name, last_name, member_id
 */
function pg_order_member_on_file($order_id, $user)
{
    if (!validate_contacts_access($user, true)) {
        return array();
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_membership_back.php');
    $sold = pg_order_membership_sold($order_id);

    if (($sold === null) || !in_array($sold['status'], array('complete', 'exported'), true) || (array_sum(array_column($sold['lines'], 'quantity')) <= 0)) {
        return array();
    }

    $order = (array) db_item("SELECT billing_email_address, billing_first_name, billing_last_name FROM orders WHERE id = '" . (int) $order_id . "'");
    $contact_id = pg_contact_since_of('orders', (int) $order_id, (int) $sold['contact_id']);
    $contact = (array) db_item("SELECT member_id, email_address FROM contacts WHERE id = '" . (int) $contact_id . "'");
    $member_id = trim((string) ($contact['member_id'] ?? ''));
    $address = pg_order_member_on_file_address($order['billing_email_address'] ?? '', $contact['email_address'] ?? '');

    if (($address === '') || ($member_id === '')) {
        return array();
    }

    $contacts = (array) db_items(
        "SELECT id, first_name, last_name, member_id
        FROM contacts
        WHERE " . pg_email_address_sql('email_address', $address) . " AND (member_id <> '')
        ORDER BY id
        LIMIT 200");

    return array_values(array_filter(
        pg_order_member_on_file_pick($contacts, $order['billing_first_name'] . ' ' . $order['billing_last_name'], $contact_id, $member_id),
        function ($contact) use ($user) {
            return pg_can_open_contact($user, $contact['id'], true);
        }));
}

/**
 * The notice of View Order: the contact on file with its member number, or
 * how many there are, with the view that merges them for staff who may.
 *
 * @param int   $order_id
 * @param array $user
 * @return string HTML, '' when there is nothing to say
 */
function pg_order_member_on_file_html($order_id, $user)
{
    $contacts = pg_order_member_on_file($order_id, $user);

    if (!$contacts) {
        return '';
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/contact_list.php');

    $text = (count($contacts) === 1)
        ? lang(array(
            'string' => 'A contact with the same name and e-mail address is on file with another member number: {var:1}.',
            'vars'   => array('<a href="edit_contact.php?id=' . (int) $contacts[0]['id'] . '">' . h(trim($contacts[0]['first_name'] . ' ' . $contacts[0]['last_name'])) . ' (' . h($contacts[0]['member_id']) . ')</a>')))
        : h(lang(array(
            'string' => '{var:1} contacts with the same name and e-mail address are on file with other member numbers.',
            'vars'   => pg_format_number(count($contacts), 0))));

    return '<div class="alert theme-warning d-flex align-items-center gap-3 pg-print-none" role="alert">
            <i class="bi bi-person-vcard" aria-hidden="true"></i>
            <div class="flex-grow-1 d-flex flex-column md:flex-row align-items-start md:align-items-center gap-3">
                <div class="flex-grow-1">
                    <div>' . $text . '</div>
                    <div class="small">' . h(lang('The membership of this order went to another contact, and nothing on file was renewed.')) . '</div>
                </div>'
                . (pg_contact_list_may_merge($user) ? '<a class="pg-button pg-button-quiet" href="view_contacts.php?filter=all_duplicate_contacts">' . h(lang('All Duplicate Contacts')) . '</a>' : '') . '
            </div>
        </div>';
}
