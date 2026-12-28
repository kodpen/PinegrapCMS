<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The recipient rule of Create Campaign (add_email_campaign.php): which
 * contacts of an included contact group a campaign takes, and the two counts
 * the contact group list shows. A commercial campaign takes contacts opted in
 * globally and, for a subscription group, to that group; a transactional
 * campaign takes every contact of the group that has an address, as the
 * automatic campaign profiles and the send path already treat it. Hard and
 * soft bounces are held back at sending for every purpose.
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
 * Whether a campaign of this purpose goes only to opted-in contacts. Only
 * the transactional purpose skips the opt-in; anything else is treated as
 * commercial, so an unknown value never widens the list.
 *
 * @param mixed $purpose
 * @return bool
 */
function pg_email_campaign_opt_in_required($purpose)
{
    return $purpose !== 'transactional';
}

/**
 * The opt-in conditions of the commercial rule, joined with AND.
 *
 * @param bool $subscription_group the group's email_subscription is on
 * @return string
 */
function pg_email_campaign_opt_in_condition($subscription_group)
{
    $condition = '(contacts.opt_in = 1)';

    if ($subscription_group) {
        $condition .= ' AND ((opt_in.opt_in = 1) OR (opt_in.opt_in IS NULL))';
    }

    return $condition;
}

/**
 * FROM and JOIN part of the recipient query.
 *
 * @param bool $join_opt_in join the per-group opt_in rows
 * @return string
 */
function pg_email_campaign_recipient_from($join_opt_in)
{
    $from = 'FROM contacts_contact_groups_xref
        LEFT JOIN contacts ON contacts_contact_groups_xref.contact_id = contacts.id';

    if ($join_opt_in) {
        $from .= '
        LEFT JOIN opt_in ON (contacts_contact_groups_xref.contact_id = opt_in.contact_id) AND (contacts_contact_groups_xref.contact_group_id = opt_in.contact_group_id)';
    }

    return $from;
}

/**
 * The query selecting id and address of the recipients of one included
 * group; its one placeholder is the contact group id.
 *
 * @param mixed $purpose            the campaign's purpose
 * @param bool  $subscription_group the group's email_subscription is on
 * @return string
 */
function pg_email_campaign_recipient_query($purpose, $subscription_group)
{
    $opt_in = pg_email_campaign_opt_in_required($purpose);
    $subscription_group = (bool) $subscription_group;

    $where = '(contacts_contact_groups_xref.contact_group_id = ?)';

    if ($opt_in) {
        $where .= ' AND ' . pg_email_campaign_opt_in_condition($subscription_group);
    }

    $where .= " AND (contacts.email_address != '')";

    return 'SELECT contacts.id, contacts.email_address
        ' . pg_email_campaign_recipient_from($opt_in && $subscription_group) . '
        WHERE ' . $where;
}

/**
 * How many addresses each of these groups holds (total) and how many of them
 * the commercial rule takes (opted_in), in one read. An address held by
 * several contacts counts once in any letter case, and an accent makes
 * another one, as a campaign has one recipient per address
 * (pg_email_campaign_find_recipients()).
 *
 * The per-group opt_in rows are joined for a subscription group alone, so in
 * any other group the condition finds none and asks contacts.opt_in only.
 *
 * @param array $group_ids
 * @return array group id => array('total' => int, 'opted_in' => int), zeros
 *               for a group without an address
 */
function pg_email_campaign_group_counts(array $group_ids)
{
    $counts = array_fill_keys(array_map('intval', $group_ids), array('total' => 0, 'opted_in' => 0));

    if (!$counts) {
        return array();
    }

    $address = pg_email_address_exact_sql('contacts.email_address');

    $rows = db_items('SELECT
            contacts_contact_groups_xref.contact_group_id,
            COUNT(DISTINCT ' . $address . ') AS total,
            COUNT(DISTINCT CASE WHEN ' . pg_email_campaign_opt_in_condition(true) . ' THEN ' . $address . ' END) AS opted_in
        FROM contacts_contact_groups_xref
        INNER JOIN contact_groups ON contact_groups.id = contacts_contact_groups_xref.contact_group_id
        LEFT JOIN contacts ON contacts_contact_groups_xref.contact_id = contacts.id
        LEFT JOIN opt_in ON (contact_groups.email_subscription = 1) AND (contacts_contact_groups_xref.contact_id = opt_in.contact_id) AND (contacts_contact_groups_xref.contact_group_id = opt_in.contact_group_id)
        WHERE (contacts_contact_groups_xref.contact_group_id IN (' . implode(', ', array_keys($counts)) . ")) AND (contacts.email_address != '')
        GROUP BY contacts_contact_groups_xref.contact_group_id");

    foreach ($rows as $row) {
        $counts[(int) $row['contact_group_id']] = array('total' => (int) $row['total'], 'opted_in' => (int) $row['opted_in']);
    }

    return $counts;
}

/**
 * A contact group's name with its counts, escaped for HTML: "Orders (23,
 * opted in 3)", or "News (5)" when every contact is opted in. Both counts
 * are printed so a change of purpose needs no reload.
 *
 * @param string $name
 * @param mixed  $total
 * @param mixed  $opted_in
 * @return string
 */
function pg_email_campaign_group_label($name, $total, $opted_in)
{
    $total = (int) $total;
    $opted_in = (int) $opted_in;

    if ($opted_in === $total) {
        $counts = pg_format_number($total, 0);
    } else {
        $counts = lang(array('string' => '{var:1}, opted in {var:2}', 'vars' => array(pg_format_number($total, 0), pg_format_number($opted_in, 0))));
    }

    return h($name) . ' (' . h($counts) . ')';
}

/**
 * Why Create Campaign lists no contact group, and what the person may do
 * about it, from the counts and the rights. Pure.
 *
 * Cases: 'no_group' (the site has no contact group), 'no_access' (groups
 * exist, the person reaches none), 'no_address' (the person reaches groups,
 * none has a contact with an e-mail address). Doors: 'add_contact_group'
 * for no_group, 'add_contact' and 'import_contacts' for no_address, each
 * only with its right.
 *
 * @param int  $site_groups      contact groups on the site
 * @param int  $reachable_groups groups the person reaches
 * @param int  $listed_groups    reachable groups with a contact with an address
 * @param bool $may_contacts     may open Contacts (validate_contacts_access())
 * @param bool $may_add_group    may create a contact group (role < 3)
 * @return array|null null when a group is listed, else case and doors
 */
function pg_email_campaign_recipients_note($site_groups, $reachable_groups, $listed_groups, $may_contacts, $may_add_group)
{
    if ((int) $listed_groups > 0) {
        return null;
    }

    if ((int) $site_groups <= 0) {
        return array('case' => 'no_group', 'doors' => $may_add_group ? array('add_contact_group') : array());
    }

    if ((int) $reachable_groups <= 0) {
        return array('case' => 'no_access', 'doors' => array());
    }

    return array('case' => 'no_address', 'doors' => $may_contacts ? array('add_contact', 'import_contacts') : array());
}

/**
 * The recipients card's note when no group is listed, as HTML: what is
 * missing, the doors the person may open, and that the address below still
 * takes the message.
 *
 * @param array $note pg_email_campaign_recipients_note()
 * @return string
 */
function pg_email_campaign_recipients_note_html($note)
{
    $texts = array(
        'no_group'   => lang('There is no contact group yet.'),
        'no_access'  => lang('You have no contact group to send to. Ask an administrator.'),
        'no_address' => lang('No contact group has a contact with an e-mail address yet.'),
    );

    $doors = array(
        'add_contact_group' => array('add_contact_group.php', 'bi-people', lang('Create Contact Group')),
        'add_contact'       => array('add_contact.php', 'bi-person-plus', lang('Create Contact')),
        'import_contacts'   => array('import_contacts.php', 'bi-upload', lang('Import')),
    );

    $links = '';

    foreach ($note['doors'] as $door) {
        if (isset($doors[$door])) {
            $links .= '<a class="pg-button pg-button-quiet pg-button-sm" href="' . h($doors[$door][0]) . '"><i class="bi ' . $doors[$door][1] . '" aria-hidden="true"></i>' . h($doors[$door][2]) . '</a>';
        }
    }

    return '<div class="pg-campaign-recipients-note" data-pg-recipients-note="' . h($note['case']) . '">'
        . '<p class="pg-text-2 mb-2">' . h($texts[$note['case']] ?? $texts['no_access']) . '</p>'
        . (($links !== '') ? '<div class="d-flex flex-wrap gap-2 mb-2">' . $links . '</div>' : '')
        . '<p class="pg-text-meta mb-0">' . h(lang('You can still send the message to the address below.')) . '</p>'
        . '</div>';
}
