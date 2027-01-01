<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What the question of a contact merge says of member numbers: a contact has
 * one, so of two that meet one goes with the merged contact, though
 * certificates and lists may name it. Which one stays is decided by the merge
 * itself (pg_contact_merge_membership()); here it is only read.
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

// The groups with two member numbers that are looked at for a question; each
// asks the database whether it may be merged.
define('PG_CONTACT_MERGE_MEMBER_GROUPS_MOST', 200);

/**
 * A member number as two of them are compared: without outer blanks and
 * letter case, as the database compares them. Pure.
 *
 * @param array $contact member_id
 * @return string '' for none
 */
function pg_contact_merge_member_id_key(array $contact)
{
    return mb_strtolower(trim((string) ($contact['member_id'] ?? '')), 'UTF-8');
}

/**
 * The contacts of every group a merge would pair in which two member numbers
 * meet. Pure but for the site's country.
 *
 * @param array $contacts rows of pg_contact_merge_select()
 * @param bool  $by_hand  whether a person ticked them, as for merge_contacts()
 * @return array[] lists of contact ids, one a group
 */
function pg_contact_merge_member_id_groups(array $contacts, $by_hand)
{
    if (count(array_filter(array_unique(array_map('pg_contact_merge_member_id_key', $contacts)), 'strlen')) < 2) {
        return array();
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/contact_duplicates.php');
    $pairs = $by_hand ? pg_contact_merge_phone_groups($contacts, pg_sms_site_country())['pairs'] : array();
    $numbers = array();
    $ids = array();

    foreach (pg_contact_merge_keyed($contacts, $pairs) as $contact) {
        $key = pg_contact_merge_member_id_key($contact);

        if ($key !== '') {
            $numbers[$contact['merge_key']]['n' . $key] = true;
            $ids[$contact['merge_key']][] = (int) $contact['id'];
        }
    }

    return array_values(array_intersect_key($ids, array_filter($numbers, function ($met) {
        return count($met) > 1;
    })));
}

/**
 * The member number that stays and the ones that go when a group becomes one
 * contact. Pure.
 *
 * @param array   $keep   the contact that stays
 * @param array[] $merged the merged ones, newest first
 * @return array|null null when no number goes; else stays, end (Y-m-d, '' for
 *                    a membership without an end), goes (list)
 */
function pg_contact_merge_member_id_outcome(array $keep, array $merged)
{
    $membership = pg_contact_merge_membership($keep, $merged) + $keep;
    $goes = array();

    foreach (array_merge(array($keep), $merged) as $contact) {
        $key = pg_contact_merge_member_id_key($contact);

        if (($key !== '') && ($key !== pg_contact_merge_member_id_key($membership))) {
            $goes['n' . $key] = trim((string) $contact['member_id']);
        }
    }

    if (!$goes) {
        return null;
    }

    $end = $membership['expiration_date'] ?? '';

    return array(
        'stays' => trim((string) $membership['member_id']),
        'end' => pg_order_membership_lifetime($membership['member_id'], $end) ? '' : (string) $end,
        'goes' => array_values($goes),
    );
}

/**
 * The member numbers a merge of these contacts keeps and drops, by the groups
 * the merge itself makes (pg_contact_merge_plan()).
 *
 * @param array $contacts rows of pg_contact_merge_select()
 * @param bool  $by_hand
 * @return array found (pg_contact_merge_member_id_outcome() with contact, the
 *               row that stays), more (whether groups were left unread)
 */
function pg_contact_merge_member_ids(array $contacts, $by_hand)
{
    $groups = pg_contact_merge_member_id_groups($contacts, $by_hand);
    $answer = array('found' => array(), 'more' => count($groups) > PG_CONTACT_MERGE_MEMBER_GROUPS_MOST);

    if (!$groups) {
        return $answer;
    }

    $only = array_flip(array_merge(...array_slice($groups, 0, PG_CONTACT_MERGE_MEMBER_GROUPS_MOST)));
    $refused = array();

    foreach (pg_contact_merge_plan($contacts, $by_hand, $refused, $only) as $group) {
        $outcome = pg_contact_merge_member_id_outcome($group['keep'], $group['merged']);

        if ($outcome !== null) {
            $answer['found'][] = $outcome + array('contact' => $group['keep']);
        }
    }

    return $answer;
}

/**
 * The lines of Merge Selected's question: for each contact that stays the
 * number it keeps, the end of its membership and the numbers that go, ten
 * contacts at most.
 *
 * @param array $contacts the ticked rows
 * @return string plain text, '' when no number goes
 */
function pg_contact_merge_member_ids_text(array $contacts)
{
    $numbers = pg_contact_merge_member_ids($contacts, true);

    if (!$numbers['found']) {
        return '';
    }

    $label = pg_member_id_label(defined('MEMBER_ID_LABEL') ? MEMBER_ID_LABEL : '');
    $lines = array();

    foreach (array_slice($numbers['found'], 0, 10) as $one) {
        $name = trim((string) $one['contact']['email_address']);
        $name = ($name !== '') ? $name : pg_contact_heading_name($one['contact']);
        $vars = array(($name !== '') ? $name : lang('No name'), $label, $one['stays'], implode(', ', $one['goes']));

        $lines[] = ($one['end'] === '')
            ? lang(array('string' => '{var:1}: {var:2} {var:3} stays (no end date), goes: {var:4}', 'vars' => $vars))
            : lang(array('string' => '{var:1}: {var:2} {var:3} stays (until {var:5}), goes: {var:4}', 'vars' => array_merge($vars, array(prepare_form_data_for_output($one['end'], 'date', false)))));
    }

    if (count($numbers['found']) > 10) {
        $lines[] = lang(array('string' => '{var:1} more contact(s)', 'vars' => pg_format_number(count($numbers['found']) - 10, 0) . ($numbers['more'] ? '+' : '')));
    }

    return lang('A contact has one member number. The number of the membership that runs longest stays with its end date, the others go:') . "\n" . implode("\n", $lines);
}

/**
 * The one line of the Merge button's question, which takes every contact of
 * the view: how many member numbers go.
 *
 * @param array $contacts pg_contact_duplicates_to_merge()
 * @return string plain text, '' when none goes
 */
function pg_contact_merge_member_ids_count_text(array $contacts)
{
    $numbers = pg_contact_merge_member_ids($contacts, false);
    $count = array_sum(array_map('count', array_column($numbers['found'], 'goes')));

    return ($count > 0) ? lang(array(
        'string' => 'Member numbers that go: {var:1}. A contact has one member number, and that of the membership that runs longest stays.',
        'vars'   => pg_format_number($count, 0) . ($numbers['more'] ? '+' : ''))) : '';
}

/**
 * Whether two contacts of one address have different member numbers, asked
 * before the whole view is read for the Merge button's question.
 *
 * @return bool
 */
function pg_contact_merge_member_ids_met()
{
    return (bool) db_value("SELECT 1 FROM contacts WHERE (member_id <> '') AND (email_address <> '') GROUP BY email_address HAVING MIN(member_id) <> MAX(member_id) LIMIT 1");
}
