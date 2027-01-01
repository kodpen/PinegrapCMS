<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What the question of a contact merge says of member numbers: a contact has
 * one, so of two that meet one goes with the merged contact, though
 * certificates and lists may name it. Which one stays is decided by the merge
 * itself (pg_contact_merge_membership()); here it is only read, and told how
 * old a number is that came with an earlier merge.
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
 * Tells of the contacts of groups in which two member numbers meet which one
 * came from an older contact in an earlier merge: that contact's number is
 * how old the member number is, not the one of the contact it is on now.
 *
 * @param array[] $groups keep, merged (rows with id and member_id)
 * @return array[] the groups, number_from on the rows it is known of
 */
function pg_contact_merge_numbers_from(array $groups)
{
    $ids = array();

    foreach ($groups as $index => $group) {
        $rows = array_merge(array($group['keep']), $group['merged']);

        if (count(array_filter(array_unique(array_map('pg_contact_merge_number_key', $rows)), 'strlen')) > 1) {
            $ids[$index] = array_map('intval', array_column($rows, 'id'));
        }
    }

    if (!$ids || !pg_audit_ready()) {
        return $groups;
    }

    // Few contacts were merged into before: only those are read one by one.
    $merged_into = array();

    foreach (array_chunk(array_merge(...array_values($ids)), 1000) as $chunk) {
        $merged_into += array_flip((array) db_values("SELECT DISTINCT entity_id FROM audit_log WHERE (entity_type = 'contact') AND (entity_id IN (" . implode(', ', $chunk) . ")) AND (action = 'merge')"));
    }

    $tell = function (array $row) use ($merged_into) {
        $key = pg_contact_merge_number_key($row);

        return (($key !== '') && isset($merged_into[(int) $row['id']]))
            ? array('number_from' => pg_contact_merge_number_from((int) $row['id'], $key)) + $row : $row;
    };

    foreach (array_keys($ids) as $index) {
        $groups[$index]['keep'] = $tell($groups[$index]['keep']);
        $groups[$index]['merged'] = array_map($tell, $groups[$index]['merged']);
    }

    return $groups;
}

/**
 * The oldest contact a member number was on before merges brought it to this
 * contact, by the merge lines of the trail and the cards on the delete lines
 * beside them. A number typed by hand since, or a merge the trail no longer
 * keeps, leaves the contact itself.
 *
 * @param int    $contact_id
 * @param string $key    pg_contact_merge_number_key()
 * @param int    $before only merge lines before this one, 0 for all of them
 * @param int    $steps  merges followed so far
 * @return int
 */
function pg_contact_merge_number_from($contact_id, $key, $before = 0, $steps = 0)
{
    $from = (int) $contact_id;

    if ($steps >= 10) {
        return $from;
    }

    $lines = db_items("SELECT id, created_at, request_id, after_json FROM audit_log
        WHERE (entity_type = 'contact') AND (entity_id = '" . (int) $contact_id . "') AND (action = 'merge')" . (($before > 0) ? " AND (id < '" . (int) $before . "')" : '') . "
        ORDER BY id");

    foreach (is_array($lines) ? $lines : array() as $line) {
        $after = (array) json_decode((string) $line['after_json'], true);
        $ids = is_string($after['merged_ids'] ?? null) ? array_filter(array_map('intval', explode(',', $after['merged_ids']))) : array();

        // A line of whoever had the contact's number before is not its own.
        if (!$ids || ((string) $line['request_id'] === '') || (($steps === 0) && !pg_contact_since_holds($contact_id, $line['created_at']))) {
            continue;
        }

        $older = array();

        foreach ((array) db_items("SELECT entity_id, before_json FROM audit_log WHERE (request_id = '" . e($line['request_id']) . "') AND (entity_type = 'contact') AND (action = 'delete') AND (entity_id IN (" . implode(', ', $ids) . "))") as $card) {
            if (pg_contact_merge_number_key((array) json_decode((string) $card['before_json'], true)) === $key) {
                $older[] = pg_contact_merge_number_from((int) $card['entity_id'], $key, (int) $line['id'], $steps + 1);
            }
        }

        if ($older) {
            // The contact had another number, or none, until this merge.
            $brought = array_key_exists('member_id', $after) && (pg_contact_merge_number_key($after) === $key);
            $from = $brought ? min($older) : min($from, min($older));
        }
    }

    return $from;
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
    if (count(array_filter(array_unique(array_map('pg_contact_merge_number_key', $contacts)), 'strlen')) < 2) {
        return array();
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/contact_duplicates.php');
    $pairs = $by_hand ? pg_contact_merge_phone_groups($contacts, pg_sms_site_country())['pairs'] : array();
    $numbers = array();
    $ids = array();

    foreach (pg_contact_merge_keyed($contacts, $pairs) as $contact) {
        $key = pg_contact_merge_number_key($contact);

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
        $key = pg_contact_merge_number_key($contact);

        if (($key !== '') && ($key !== pg_contact_merge_number_key($membership))) {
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

    return lang('A contact has one member number. The number of the contact made first stays, with the end date of the membership that runs longest. The others go:') . "\n" . implode("\n", $lines);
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
        'string' => 'Member numbers that go: {var:1}. A contact has one member number, and that of the contact made first stays.',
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
