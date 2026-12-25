<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Who of the contacts put into a group the "joined a group" campaign
 * profiles hear about when a person has more than one contact. A file
 * imported again and a form sent by somebody already on file each make a new
 * contact, which joined the group its person was in already: they were
 * thanked for joining a second time. A manual campaign writes to an address
 * once; so do these.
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
 * The added contacts whose address no other member of the group was mailed
 * at: neither one who was there before nor one added earlier in the same
 * list. A member who takes no mail of the group counts for nobody, since it
 * was never mailed. A contact without an address or without a row is left as
 * it is. Pure.
 *
 * @param int[]   $added   contact ids, in the order they were added
 * @param array[] $members pg_contact_group_joined_members_query() rows
 * @return int[]
 */
function pg_contact_group_first_joins(array $added, array $members)
{
    $added = array_map('intval', $added);
    $is_new = array_flip($added);
    $rows = array();
    $mailed = array();

    foreach ($members as $member) {
        $id = (int) $member['id'];
        $address = mb_strtolower(trim((string) $member['email_address']), 'UTF-8');
        $rows[$id] = array('address' => $address, 'taken' => (int) $member['taken'] === 1);

        if (($address !== '') && $rows[$id]['taken'] && !isset($is_new[$id])) {
            $mailed[$address] = true;
        }
    }

    $first = array();

    foreach ($added as $id) {
        $row = $rows[$id] ?? array('address' => '', 'taken' => false);

        if (($row['address'] !== '') && isset($mailed[$row['address']])) {
            continue;
        }

        $first[] = $id;

        if (($row['address'] !== '') && $row['taken']) {
            $mailed[$row['address']] = true;
        }
    }

    return $first;
}

/**
 * The query reading a group's members who share an address with one of the
 * added contacts, these included: id, email_address and taken (1 when the
 * contact takes the group's mail: any member for transactional profiles, one
 * opted in and still on the group's list for commercial ones). Pure.
 *
 * @param int   $group_id
 * @param int[] $added
 * @param bool  $commercial
 * @return string
 */
function pg_contact_group_joined_members_query($group_id, array $added, $commercial)
{
    $taken = $commercial
        ? 'CASE WHEN (contacts.opt_in = 1) AND ((contact_groups.email_subscription <> 1) OR (opt_in.opt_in IS NULL) OR (opt_in.opt_in <> 0)) THEN 1 ELSE 0 END'
        : '1';

    return "SELECT contacts.id, contacts.email_address, " . $taken . " AS taken
        FROM contacts_contact_groups_xref
        INNER JOIN contacts ON contacts.id = contacts_contact_groups_xref.contact_id
        INNER JOIN contact_groups ON contact_groups.id = contacts_contact_groups_xref.contact_group_id
        LEFT JOIN opt_in ON (opt_in.contact_id = contacts.id) AND (opt_in.contact_group_id = contact_groups.id)
        WHERE (contacts_contact_groups_xref.contact_group_id = '" . (int) $group_id . "')
            AND EXISTS (SELECT 1 FROM contacts AS joined
                WHERE (joined.email_address <> '') AND " . pg_email_address_outer_sql('joined.email_address', 'contacts.email_address', 'contacts.id') . " AND joined.id IN (" . implode(',', array_map('intval', $added)) . '))';
}

/**
 * A contact_group.members_changed event as the campaign profiles hear it: of
 * its added contacts only those of pg_contact_group_first_joins(). Nothing is
 * read while no enabled profile follows the group. Every other listener
 * (webhooks, flows) keeps the whole list.
 *
 * @param string $event
 * @param array  $data  id, name, added, removed
 * @return array
 */
function pg_contact_group_joins_once($event, array $data)
{
    $group_id = (int) ($data['id'] ?? 0);

    if (((string) $event !== 'contact_group.members_changed') || ($group_id <= 0) || empty($data['added'])) {
        return $data;
    }

    $purposes = (array) db_values("SELECT DISTINCT purpose FROM email_campaign_profiles
        WHERE (enabled = '1') AND (action = 'contact_group_joined') AND (action_item_id = '" . $group_id . "')");

    if (!$purposes) {
        return $data;
    }

    $added = array_values(array_unique(array_map('intval', (array) $data['added'])));
    $members = array();

    foreach (array_chunk($added, 500) as $ids) {
        foreach ((array) db_items(pg_contact_group_joined_members_query($group_id, $ids, in_array('commercial', $purposes, true))) as $member) {
            $members[(int) $member['id']] = $member;
        }
    }

    $data['added'] = pg_contact_group_first_joins($added, $members);

    return $data;
}
