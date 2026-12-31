<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The contacts list (view_contacts.php) on the list table driver
 * (includes/fn/list_table.php), shared by the screen, its export,
 * delete-all and merge paths, the driver's list_table_rows action and the
 * selected-row actions (edit_contacts.php, pg_contact_list_selected_ids()).
 *
 * The view comes from the address (filter); the date range, the contact
 * group or, with the advanced filters on, the checked groups and the other
 * boxes live in the session (the screen copies its request into it).
 * pg_contact_list_filter() turns them into one FROM and WHERE with bound
 * values. A user with the user role sees only the contacts of the groups
 * they may edit; the groups they asked for are checked again here, so the
 * rows action does not rely on the screen having done it.
 *
 * The duplicates view lists the contacts that share an address or a phone
 * number (includes/fn/contact_duplicates.php), a contact tied to a user
 * account before the other copies of its address (pg_contact_list_duplicates_order()); that
 * order is made in PHP, so the view is printed whole (the driver's browser
 * mode) instead of being read in batches.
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

require_once(PG_FUNCTIONS_DIR . '/includes/fn/contact_list_edit.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/sms.php');

/**
 * Whether this user may merge duplicate contacts: a role above the user role
 * (3). The duplicates view is not offered to role 3 either; the merge action
 * asks this itself, as it runs on whatever filter the request names.
 *
 * @param array $user the user row (role)
 * @return bool
 */
function pg_contact_list_may_merge($user)
{
    return isset($user['role']) && ((int) $user['role'] < 3);
}

/**
 * The views the filter menu offers to a user of this role.
 *
 * @param int $role the viewer's role
 * @return array filter => label
 */
function pg_contact_list_filters($role)
{
    $filters = array(
        'all_my_contacts' => lang('All My Contacts'),
        'my_subscribers' => lang('My Subscribers'),
        'my_affiliates' => lang('My Affiliates'),
        'my_customers' => lang('My Customers'),
    );

    // The contacts the interest score calls hot, once the scores are kept.
    if (pg_contact_list_hot_ready()) {
        $filters['hot_contacts'] = lang('Hot Contacts');
    }

    $filters += array(
        'my_members' => lang('My Members'),
        'my_active_members' => lang('My Active Members'),
        'my_expired_members' => lang('My Expired Members'),
        'my_unregistered_members' => lang('My Unregistered Members'),
        'my_contacts_by_user' => lang('My Contacts by User'),
        'my_contacts_by_business_address' => lang('My Contacts by Business Address'),
        'my_contacts_by_home_address' => lang('My Contacts by Home Address'),
        'suppressed' => lang('Suppressed Addresses'),
    );

    if ($role < 3) {
        $filters['all_duplicate_contacts'] = lang('All Duplicate Contacts');
    }

    return $filters;
}

/**
 * Whether the user may read this view (pg_contact_list_filter_name()'s
 * answer): the default one or one of the menu for their role. The screen
 * refuses the duplicates view to the user role itself; the list's source
 * asks this, as its rows action and the selected-row actions take the view
 * from the request.
 *
 * @param array  $user   the viewer (role)
 * @param string $filter
 * @return bool
 */
function pg_contact_list_view_allowed($user, $filter)
{
    return ($filter === 'default') || array_key_exists((string) $filter, pg_contact_list_filters((int) ($user['role'] ?? 3)));
}

/**
 * Whether the scores the Hot Contacts view reads are kept (the visitor
 * journey's contact_scores table, LJ1b).
 *
 * @return bool
 */
function pg_contact_list_hot_ready()
{
    return function_exists('pg_schema_has') && pg_schema_has('contact_scores', 'hot');
}

/**
 * The view a request names: 'default' when none is given or the name is not
 * a view (both list like All My Contacts).
 *
 * @param mixed $filter
 * @return string
 */
function pg_contact_list_filter_name($filter)
{
    if (!is_string($filter) || !array_key_exists($filter, pg_contact_list_filters(0))) {
        return 'default';
    }

    return $filter;
}

/**
 * The address columns' prefix of an address view, '' for the other views.
 *
 * @param string $filter
 * @return string
 */
function pg_contact_list_address_prefix($filter)
{
    if ($filter == 'my_contacts_by_business_address') {
        return 'business_';
    }

    if ($filter == 'my_contacts_by_home_address') {
        return 'home_';
    }

    return '';
}

/**
 * The contact groups the user may edit, by name.
 *
 * @param array $user the viewer (validate_user())
 * @return array list of array('id', 'name')
 */
function pg_contact_list_groups($user)
{
    $groups = array();

    foreach (db_items("SELECT id, name FROM contact_groups ORDER BY name") as $row) {
        if (validate_contact_group_access($user, $row['id']) == true) {
            $groups[] = $row;
        }
    }

    return $groups;
}

/**
 * How many contacts each of these groups holds, in one read: the number
 * get_number_of_contacts() gives for one group. A membership whose contact is
 * gone is not counted, and a contact listed twice in a group counts twice.
 * The join starts at the memberships: read from the contacts, 300,000
 * memberships took over twice as long.
 *
 * With $whole_site the memberships are counted from their index and those
 * whose contact is gone are taken off, looked for in the whole table once: a
 * third to a half faster than the join when the groups hold most of the
 * site's memberships, slower when they hold few of them. The derived table's
 * LIMIT keeps the server from grouping while it looks, which costs the gain.
 *
 * @param array $group_ids
 * @param bool  $whole_site whether these are all the groups of the site
 * @return array group id => int, 0 for a group without contacts
 */
function pg_contact_group_counts(array $group_ids, $whole_site = false)
{
    $counts = array_fill_keys(array_map('intval', $group_ids), 0);

    if (!$counts) {
        return array();
    }

    if ($whole_site) {
        $rows = db_items("SELECT contact_group_id, COUNT(*) AS contacts FROM contacts_contact_groups_xref GROUP BY contact_group_id");
        $gone = db_items("SELECT contact_group_id, COUNT(*) AS contacts
            FROM (
                SELECT contact_group_id
                FROM contacts_contact_groups_xref
                WHERE contact_id NOT IN (SELECT id FROM contacts)
                LIMIT 1000000000
            ) AS gone
            GROUP BY contact_group_id");

        foreach (array(1 => $rows, -1 => $gone) as $sign => $group_rows) {
            foreach ($group_rows as $row) {
                $group_id = (int) $row['contact_group_id'];

                if (isset($counts[$group_id])) {
                    // A contact deleted between the two reads is taken off
                    // once more than it was counted.
                    $counts[$group_id] = max(0, $counts[$group_id] + $sign * (int) $row['contacts']);
                }
            }
        }

        return $counts;
    }

    $rows = db_items("SELECT contacts_contact_groups_xref.contact_group_id, COUNT(contacts.id) AS contacts
        FROM contacts_contact_groups_xref
        LEFT JOIN contacts ON contacts.id = contacts_contact_groups_xref.contact_id
        WHERE contacts_contact_groups_xref.contact_group_id IN (" . implode(', ', array_keys($counts)) . ")
        GROUP BY contacts_contact_groups_xref.contact_group_id");

    foreach ($rows as $row) {
        $counts[(int) $row['contact_group_id']] = (int) $row['contacts'];
    }

    return $counts;
}

/**
 * The contact groups a mass delete ran on, for its notice and log line: the
 * picked groups (advanced filters) or the one group of the picker. The names
 * are plain text: the log line stores them as they are (Site Log escapes
 * once), and the screen escapes the result where it enters the HTML notice.
 * An id the user has no access to, or of a group deleted meanwhile, is left
 * out.
 *
 * @param bool         $advanced     whether the advanced filters are on
 * @param array|string $picked       the advanced filters' picked group ids
 * @param string       $group_filter the picker's group id, [All] or [None]
 * @param array        $groups       the user's groups (pg_contact_list_groups())
 * @return string plain-text, comma-separated names
 */
function pg_contact_list_deleted_groups_label($advanced, $picked, $group_filter, array $groups)
{
    $none = '[' . lang('None') . ']';
    $all = '[' . lang('All') . ']';

    $names = array();
    foreach ($groups as $group) {
        $names[(string) $group['id']] = (string) $group['name'];
    }

    $label = function ($value) use ($none, $all, $names) {
        $value = is_scalar($value) ? (string) $value : '';

        if (($value === $none) || ($value === $all)) {
            return $value;
        }

        return isset($names[$value]) ? $names[$value] : '';
    };

    if (!$advanced) {
        return $label($group_filter);
    }

    $labels = array();
    foreach ((is_array($picked) ? $picked : array()) as $value) {
        $text = $label($value);

        if ($text !== '') {
            $labels[] = $text;
        }
    }

    return implode(', ', $labels);
}

/**
 * The contact groups the Organize Selected dialog offers: the ones the user
 * may edit and that are filled by hand. A group filled by rules is left
 * out, as on the import screen and the contact card: edit_contacts.php
 * refuses to change it anyway (core/audiences-doors.md).
 *
 * @param array $user   the viewer (validate_user())
 * @param array $counts pg_contact_group_counts() of the groups the user may edit
 * @return array list of array('id', 'name', 'contacts')
 */
function pg_contact_list_organize_groups($user, array $counts)
{
    $groups = array();

    foreach (db_items("SELECT id, name FROM contact_groups WHERE " . pg_audience_hand_sql() . " ORDER BY name") as $row) {
        if (validate_contact_group_access($user, $row['id']) == true) {
            $row['contacts'] = $counts[(int) $row['id']] ?? 0;
            $groups[] = $row;
        }
    }

    return $groups;
}

/**
 * How many contacts a bulk organize really changed: the distinct contact
 * ids added to or removed from any group. A contact that was already in a
 * group it was added to, or not in one it was taken from, is not counted.
 *
 * @param array $moved group id => array('added' => int[], 'removed' => int[])
 * @return int
 */
function pg_contact_list_organized_count(array $moved)
{
    $ids = array();

    foreach ($moved as $contacts) {
        foreach (array('added', 'removed') as $side) {
            if (isset($contacts[$side]) && is_array($contacts[$side])) {
                foreach ($contacts[$side] as $contact_id) {
                    $ids[(int) $contact_id] = true;
                }
            }
        }
    }

    return count($ids);
}

/**
 * The groups Organize Selected takes one contact out of: all it was asked
 * to, unless the user has the user role and the contact would be left in
 * no group they may edit, which takes it out of their reach; then none,
 * as the contact card and the list's groups cell refuse it
 * (pg_contact_form_keeps_a_group()). A group filled by rules counts as
 * kept: Organize never changes one. Pure.
 *
 * @param array    $user       the viewer (role)
 * @param array    $member_ids the ids of every group the contact is in
 * @param array    $remove_ids the groups to take it out of
 * @param callable $may_edit   group id => bool (validate_contact_group_access() for $user)
 * @return array the group ids to take it out of, as text
 */
function pg_contact_list_organize_removals($user, array $member_ids, array $remove_ids, $may_edit)
{
    $remove_ids = array_values(array_map('strval', $remove_ids));

    if ((int) ($user['role'] ?? 0) != 3) {
        return $remove_ids;
    }

    foreach (array_diff(array_map('strval', $member_ids), $remove_ids) as $group_id) {
        if (call_user_func($may_edit, $group_id)) {
            return $remove_ids;
        }
    }

    return array();
}

/**
 * The group ids an Organize Selected post names in one field: the dialog
 * posts them as one comma-separated text. Anything else (a field sent as an
 * array) names no group: explode() on it ended the request with a fatal
 * error. The ids are checked later (pg_audience_hand_ids()). Pure.
 *
 * @param mixed $value the posted add_to_contact_groups or remove_from_contact_groups
 * @return array the parts, as text
 */
function pg_contact_list_posted_group_ids($value)
{
    if (!is_string($value) || (trim($value) === '')) {
        return array();
    }

    return explode(',', $value);
}

/**
 * The group ids of an Organize Selected add that still name a group: a
 * dialog left open while a group was deleted wrote rows for a group id
 * nobody has, and the contact then showed in no group yet dropped out of
 * [None]. Pure.
 *
 * @param array $ids      the group ids to add to (whole numbers)
 * @param array $existing the ids of every contact group
 * @return array the ids kept, in their order, as whole numbers
 */
function pg_contact_list_existing_group_ids(array $ids, array $existing)
{
    $known = array();

    foreach ($existing as $id) {
        $known[(int) $id] = true;
    }

    $kept = array();

    foreach ($ids as $id) {
        if (isset($known[(int) $id])) {
            $kept[] = (int) $id;
        }
    }

    return $kept;
}

/**
 * The list's group choices kept to the ones the screen offers: the picked
 * group must be [All], [None] (above the user role) or a group the user may
 * edit, else it falls back to [All]; the advanced filters' checked groups
 * lose any other value. A deleted group, or [Tümü] left from a panel in
 * another language, otherwise stayed in the session: the list came out
 * empty while the picker, with no option to select, showed [All].
 *
 * @param array $state     the list's session values
 * @param array $group_ids the ids of the groups the user may edit
 * @param bool  $may_none  whether [None] is offered (a role above user)
 * @return array the session values
 */
function pg_contact_list_clean_groups(array $state, array $group_ids, $may_none)
{
    $all = '[' . lang('All') . ']';
    $none = '[' . lang('None') . ']';
    $allowed = array();

    foreach ($group_ids as $id) {
        $allowed[(string) $id] = true;
    }

    if ($may_none) {
        $allowed[$none] = true;
    }

    if (isset($state['contact_group'])) {
        $group = is_scalar($state['contact_group']) ? trim((string) $state['contact_group']) : '';

        if (($group !== $all) && !isset($allowed[$group])) {
            unset($state['contact_group']);
        }
    }

    if (isset($state['contact_groups'])) {
        if (!is_array($state['contact_groups'])) {
            unset($state['contact_groups']);
        } else {
            $checked = array();

            foreach ($state['contact_groups'] as $value) {
                if (is_scalar($value) && isset($allowed[(string) $value])) {
                    $checked[] = (string) $value;
                }
            }

            $state['contact_groups'] = $checked;
        }
    }

    if (!isset($state['contact_group'])) {
        $state['contact_group'] = $all;
    }

    return $state;
}

/**
 * The groups the advanced filters' form sent, read by its marker field
 * (contact_groups_sent): the ticked ones, array() when every box was
 * unticked (an unticked box is not posted at all), null for a request
 * that is not that form and leaves the kept groups as they are. Pure.
 *
 * @param array $request the request's values ($_GET)
 * @return array|null
 */
function pg_contact_list_sent_groups(array $request)
{
    if (!isset($request['contact_groups_sent'])) {
        return null;
    }

    $groups = array();

    foreach ((isset($request['contact_groups']) && is_array($request['contact_groups'])) ? $request['contact_groups'] : array() as $value) {
        if (is_scalar($value)) {
            $groups[] = (string) $value;
        }
    }

    return $groups;
}

/**
 * The list's session values after the advanced filters' toggle link
 * (?advanced_filters=true|false): turned on from off, the boxes ticked the
 * last time are dropped, so pg_contact_list_prepare() ticks them again from
 * the group picked meanwhile. Kept, a group picked while the filters were
 * off was lost the moment they opened and the list changed to the old
 * boxes. Pure.
 *
 * @param array $state the list's session values
 * @param mixed $value the request's advanced_filters, null when not sent
 * @return array
 */
function pg_contact_list_advanced_toggle(array $state, $value)
{
    if ($value === null) {
        return $state;
    }

    $on = ($value === 'true');

    if ($on && empty($state['advanced_filters'])) {
        unset($state['contact_groups']);
    }

    $state['advanced_filters'] = $on;

    return $state;
}

/**
 * The checked groups the advanced filters open with: every group the user
 * may edit, and [None] above the user role, for [All], so opening the
 * filters leaves the list as it was (without [None] the contacts in no
 * group dropped out); the picked group otherwise.
 *
 * @param string $picked    the picked group
 * @param array  $group_ids the ids of the groups the user may edit
 * @param bool   $may_none  whether [None] is offered (a role above user)
 * @return array
 */
function pg_contact_list_initial_checked($picked, array $group_ids, $may_none)
{
    if ($picked != '[' . lang('All') . ']') {
        return array((string) $picked);
    }

    $checked = array();

    foreach ($group_ids as $id) {
        $checked[] = (string) $id;
    }

    if ($may_none) {
        $checked[] = '[' . lang('None') . ']';
    }

    return $checked;
}

/**
 * Brings the list's session filters into shape: defaults for what is not
 * set yet, the groups kept to the ones the user may pick, the checked
 * groups of the advanced filters started from the picked group, and the
 * date range of this request (pg_list_period_state()): unless the user
 * picked one, the oldest contact to today, worked out on every request, so
 * a session open past midnight still lists the contacts added since.
 *
 * @param array    $user    the viewer (validate_user())
 * @param array    $groups  pg_contact_list_groups()'s answer
 * @param array    $request the request's range values (the screen's
 *                          $_REQUEST; the paging action sends none)
 * @param int|null $now     the current time; time() when null
 * @return bool whether the range holds every contact but those of a later
 *              day, for pg_contact_list_filter()
 */
function pg_contact_list_prepare($user, $groups, array $request = array(), $now = null)
{
    $state = &$_SESSION['software']['view_contacts'];

    if (!is_array($state)) {
        $state = array();
    }

    if (!isset($state['show_contact_groups'])) {
        $state['show_contact_groups'] = false;
    }

    if (!isset($state['advanced_filters'])) {
        $state['advanced_filters'] = false;
    }

    $group_ids = array();

    foreach ($groups as $group) {
        $group_ids[] = $group['id'];
    }

    $may_none = ($user['role'] < 3);
    $state = pg_contact_list_clean_groups($state, $group_ids, $may_none);

    if (($state['advanced_filters'] == true) && !isset($state['contact_groups'])) {
        $state['contact_groups'] = pg_contact_list_initial_checked($state['contact_group'], $group_ids, $may_none);
    }

    // The range starts with the oldest contact; with none, the default month.
    $now = ($now === null) ? time() : (int) $now;
    $oldest = pg_contact_list_range_start(db_value("SELECT MIN(timestamp) FROM contacts"));
    $state = pg_list_period_state($state, $request, $now, $oldest);
    list($start, $stop) = pg_contact_list_period($state);

    return ($oldest !== null) && ($start <= $oldest) && ($stop >= $now);
}

/**
 * The first and the last second of the session's date range.
 *
 * @param array $state the list's session filters
 * @return array array(int, int)
 */
function pg_contact_list_period(array $state)
{
    return array(
        mktime(0, 0, 0, (int) $state['start_month'], (int) $state['start_day'], (int) $state['start_year']),
        mktime(23, 59, 59, (int) $state['stop_month'], (int) $state['stop_day'], (int) $state['stop_year']),
    );
}

/**
 * The start of the list's default range from the oldest contact's
 * timestamp (MIN(timestamp), NULL with no contact): null with no contact,
 * so the range takes the default month; cast to 0 it started on
 * "January 1, 1970". Pure.
 *
 * @param mixed $oldest
 * @return int|null
 */
function pg_contact_list_range_start($oldest)
{
    return (($oldest === null) || ($oldest === '')) ? null : (int) $oldest;
}

/**
 * The first moment of the year picker: the oldest contact, or a month ago
 * with no contact (the default range's start, pg_list_period_default()).
 * Pure.
 *
 * @param mixed $oldest MIN(timestamp) of contacts
 * @param int   $now
 * @return int
 */
function pg_contact_list_year_start($oldest, $now)
{
    $start = pg_contact_list_range_start($oldest);

    return ($start === null) ? pg_calendar_days_later(-31, $now) : $start;
}

/**
 * The table's line when the site has no contact at all: the sentence and
 * the two ways to add one, Create Contact and Import (both open to whoever
 * may open the list, validate_contacts_access()), as HTML. Buttons, as the
 * Forms list's "New form" and Create Campaign's doors: two bare links side
 * by side read as one phrase.
 *
 * @return string
 */
function pg_contact_list_none_empty()
{
    return h(lang('No contact yet.'))
        . ' <a class="pg-button pg-button-quiet pg-button-sm" href="add_contact.php"><i class="bi bi-person-plus" aria-hidden="true"></i>' . h(lang('Create Contact')) . '</a>'
        . ' <a class="pg-button pg-button-quiet pg-button-sm" href="import_contacts.php"><i class="bi bi-upload" aria-hidden="true"></i>' . h(lang('Import')) . '</a>';
}

/**
 * The table's empty line, as HTML, '' for the driver's "No records found."
 * (a filter or search that matches nothing): the Hot Contacts view's own
 * line, else the doors to a first contact when the site has none. Pure.
 *
 * @param string $filter       the view
 * @param bool   $has_contacts whether the site has any contact
 * @param bool   $settings     whether the viewer may change the hot rule (role < 3)
 * @return string
 */
function pg_contact_list_empty_text($filter, $has_contacts, $settings)
{
    if ($filter == 'hot_contacts') {
        return pg_contact_list_hot_empty($settings);
    }

    return $has_contacts ? '' : pg_contact_list_none_empty();
}

/**
 * A value of the list's session filters as text, '' when unset or not text.
 *
 * @param array  $state
 * @param string $key
 * @return string
 */
function pg_contact_list_value($state, $key)
{
    return (isset($state[$key]) && is_scalar($state[$key])) ? trim((string) $state[$key]) : '';
}

/**
 * The view's own condition, heading and membership label.
 *
 * @param string $filter pg_contact_list_filter_name()'s answer
 * @return array array('join', 'condition', 'params', 'heading', 'subheading',
 *               'membership_label' (or null when the view is no membership view),
 *               'duplicates' (the duplicates view's pg_contact_duplicate_groups()))
 */
function pg_contact_list_view($filter)
{
    $view = array('join' => '', 'condition' => '', 'params' => array(), 'membership_label' => null, 'duplicates' => array(),
        'heading' => lang('All My Contacts'), 'subheading' => lang('All contacts, subscribers, members, and affiliates that I can edit.'));
    $active = "((contacts.expiration_date >= CURRENT_DATE()) OR (contacts.expiration_date = '0000-00-00'))";
    $named = "(((contacts.first_name != '') AND (contacts.last_name != '')) OR (contacts.company != ''))";

    switch ($filter) {
        case 'my_subscribers':
            $view['condition'] = "((contacts.email_address != '') AND (contacts.opt_in = '1'))";
            $view['heading'] = lang('My Subscribers');
            $view['subheading'] = lang('All my contacts that can be recipients of an email campaign.');
            break;

        case 'my_affiliates':
            $view['condition'] = "(contacts.affiliate_approved = '1')";
            $view['heading'] = lang('My Affiliates');
            $view['subheading'] = lang('All my contacts with approved affiliate status that can receive order commissions for referring visitors.');
            break;

        case 'my_customers':
            // Read as a set of ids: joined, a contact had one row per order.
            $view['condition'] = "(contacts.id IN (SELECT orders.contact_id FROM orders WHERE orders.status != 'incomplete'" . pg_contact_since_sql('orders', null) . "))";
            $view['heading'] = lang('My Customers');
            $view['subheading'] = lang('All my contacts who have submitted orders.');
            break;

        case 'hot_contacts':
            // One scores row a contact at most (its key); read through the
            // hot flag's index.
            $view['join'] = ' INNER JOIN contact_scores ON contact_scores.contact_id = contacts.id';
            $view['condition'] = '(contact_scores.hot = 1)';
            $view['heading'] = lang('Hot Contacts');
            $view['subheading'] = lang('Contacts whose interest score reached the threshold, the highest first.');
            break;

        case 'my_members':
            $view['condition'] = "(contacts.member_id != '')";
            $view['membership_label'] = lang('Member');
            $view['heading'] = lang('My Members');
            $view['subheading'] = lang('All my contacts with a member id.');
            break;

        case 'my_active_members':
            $view['condition'] = "((contacts.member_id != '') AND " . $active . ")";
            $view['membership_label'] = lang('Active Member');
            $view['heading'] = lang('My Active Members');
            $view['subheading'] = lang('All my contacts with a member id and a future expiration date.');
            break;

        case 'my_expired_members':
            $view['condition'] = "((contacts.member_id != '') AND (contacts.expiration_date < CURRENT_DATE()) AND (contacts.expiration_date != '0000-00-00'))";
            $view['membership_label'] = lang('Expired Member');
            $view['heading'] = lang('My Expired Members');
            $view['subheading'] = lang('All my contacts with a member id and a lapsed expiration date.');
            break;

        case 'my_unregistered_members':
            $view['condition'] = "((contact_user.user_contact IS NULL) AND (contacts.member_id != '') AND " . $active . ")";
            $view['membership_label'] = lang('Unregistered Member');
            $view['heading'] = lang('My Unregistered Members');
            $view['subheading'] = lang('All my contacts with a member id and valid expiration date, but cannot login due to a missing user account.');
            break;

        case 'my_contacts_by_user':
            $view['condition'] = "(contacts.id = contact_user.user_contact)";
            $view['heading'] = lang('My Contacts by User');
            $view['subheading'] = lang('All my contacts that have also registered through the website.');
            break;

        case 'my_contacts_by_business_address':
        case 'my_contacts_by_home_address':
            $p = 'contacts.' . pg_contact_list_address_prefix($filter);
            $view['condition'] = "(" . $named . " AND ((" . $p . "address_1 != '') AND (" . $p . "city != '') AND (" . $p . "state != '') AND (" . $p . "zip_code != '')))";
            $view['heading'] = ($filter == 'my_contacts_by_business_address') ? lang('My Contacts by Business Address') : lang('My Contacts by Home Address');
            $view['subheading'] = ($filter == 'my_contacts_by_business_address') ? lang('All my contacts that have a business address.') : lang('All my contacts that have a home address.');
            break;

        case 'suppressed':
            // Before the bounce record exists nobody is suppressed.
            $view['condition'] = pg_mail_bounces_ready() ? pg_mail_bounce_suppressed_sql('contacts.email_address', pg_mail_bounce_idn_aliases()) : '(1 = 0)';
            $view['heading'] = lang('Suppressed Addresses');
            $view['subheading'] = lang('All my contacts whose e-mail address bounced, complained or was blocked, so no e-mail is sent to them.');
            break;

        case 'all_duplicate_contacts':
            // The contacts that share an address or a phone number. The ids
            // are integers of the database, written into the condition: a
            // statement takes 65,535 placeholders at most.
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/contact_duplicates.php');
            $groups = pg_contact_duplicates_read();
            $view['duplicates'] = $groups ? $groups : array();
            $view['condition'] = $view['duplicates'] ? '(contacts.id IN (' . implode(',', array_keys($view['duplicates'])) . '))' : '(1 = 0)';

            $view['heading'] = lang('All Duplicate Contacts');
            $view['subheading'] = lang('All contacts that share an e-mail address or a phone number with another contact.');
            break;
    }

    return $view;
}

/**
 * Whether a view is cut to the date range on screen (the contact's last
 * change). The duplicates, hot and suppressed views show a state of today,
 * whenever the contact last changed, so they read none. Pure.
 *
 * @param string $filter pg_contact_list_filter_name()'s answer
 * @return bool
 */
function pg_contact_list_reads_period($filter)
{
    return !in_array((string) $filter, array('all_duplicate_contacts', 'hot_contacts', 'suppressed'), true);
}

/**
 * The list's FROM, WHERE and ORDER BY for one view, from the session
 * filters, with their values in the order the placeholders take them.
 *
 * @param array  $user   the viewer (validate_user())
 * @param string $filter pg_contact_list_filter_name()'s answer
 * @param array  $groups pg_contact_list_groups()'s answer
 * @param bool   $whole  whether the date range holds every contact
 *                       (pg_contact_list_prepare())
 * @return array
 */
function pg_contact_list_filter($user, $filter, $groups, $whole = false)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/list_table.php');

    $state = $_SESSION['software']['view_contacts'] ?? array();
    $all = '[' . lang('All') . ']';
    $none = '[' . lang('None') . ']';
    $duplicates = ($filter == 'all_duplicate_contacts');
    $advanced = !$duplicates && (($state['advanced_filters'] ?? false) == true);
    $group_filter = $duplicates ? $all : pg_contact_list_value($state, 'contact_group');
    $view = pg_contact_list_view($filter);

    $conditions = array();
    $params = $view['params'];

    if ($view['condition'] !== '') {
        $conditions[] = $view['condition'];
    }

    if (pg_contact_list_reads_period($filter)) {
        // A range that holds every contact is no use as an index range, but
        // the server guesses it at half the table and MariaDB then read each
        // contact through the index, one by one. The + 0 takes the range
        // away; an index that holds all a read needs is still scanned.
        $column = $whole ? 'contacts.timestamp + 0' : 'contacts.timestamp';
        $conditions[] = '(' . $column . ' >= ?) AND (' . $column . ' <= ?)';
        $params = array_merge($params, pg_contact_list_period($state));
    }

    // The contact groups: the checked ones, the picked one, or for a user
    // with the user role every group they may edit.
    $group_params = array();
    $group_condition = '';
    $few = in_array($filter, array('my_affiliates', 'my_members', 'my_active_members', 'my_expired_members', 'my_unregistered_members', 'hot_contacts'), true);

    if ($advanced) {
        $checked = (isset($state['contact_groups']) && is_array($state['contact_groups'])) ? $state['contact_groups'] : array();
        $checked_none = false;

        foreach ($checked as $group) {
            if (!is_scalar($group)) {
                continue;
            }

            if ($group == $none) {
                $checked_none = true;
            } else {
                $group_params[] = (string) $group;
            }
        }

    } elseif ($group_filter == $all) {
        if ($user['role'] == 3) {
            foreach ($groups as $group) {
                $group_params[] = (string) $group['id'];
            }

            $group_condition = pg_contact_list_groups_sql(count($group_params), false, $few);
        }
    } elseif ($group_filter == $none) {
        $group_condition = pg_contact_list_groups_sql(0, true, $few);
    } else {
        $group_condition = pg_contact_list_groups_sql(1, false, $few);
        $group_params[] = $group_filter;
    }

    if ($advanced) {
        $boxes = array('salutation', 'first_name', 'last_name', 'suffix', 'nickname', 'company', 'title', 'department', 'office_location',
            'business_address_1', 'business_address_2', 'business_city', 'business_state', 'business_country', 'business_zip_code', 'business_phone', 'business_fax',
            'home_address_1', 'home_address_2', 'home_city', 'home_state', 'home_country', 'home_zip_code', 'home_phone', 'home_fax',
            'mobile_phone', 'email_address', 'website', 'lead_source', 'description');

        // The subscribers view only lists contacts that opted in, so its
        // opt-in box is left out; the description box filters in every view.
        if ($filter != 'my_subscribers') {
            $opt_in = pg_contact_list_value($state, 'opt_in_status');

            if ($opt_in == 'opt_in') {
                $conditions[] = "(contacts.opt_in = '1')";
            } elseif ($opt_in == 'opt_out') {
                $conditions[] = "(contacts.opt_in = '0')";
            }
        }

        $boxes[] = 'member_id';

        if (AFFILIATE_PROGRAM == true) {
            $boxes[] = 'affiliate_name';
            $boxes[] = 'affiliate_code';
        }

        // The boxes match the way the table search does, with the Turkish
        // I/ı folding (pg_list_search_where()): a plain LIKE missed
        // "Açıklama" for "AÇIKLAMA". The whole box is one term. A phone
        // is found however it is written (pg_phone_search_where()).
        foreach ($boxes as $box) {
            $value = pg_contact_list_value($state, $box);

            if ($value !== '') {
                $box_where = in_array($box, array('business_phone', 'home_phone', 'mobile_phone'), true)
                    ? pg_phone_search_where('contacts.' . $box, $value)
                    : pg_list_search_where(array($value), array(in_array($box, array('first_name', 'last_name', 'nickname', 'company'), true)
                        ? pg_name_search_column('contacts.' . $box)
                        : 'contacts.' . $box));
                $conditions[] = $box_where['sql'];
                $params = array_merge($params, $box_where['params']);
                $few = true;
            }
        }

        // A membership view sets its own membership condition.
        if ($view['membership_label'] === null) {
            $member = "(contacts.member_id != '') AND (contacts.member_id IS NOT NULL)";

            switch (pg_contact_list_value($state, 'membership_status')) {
                case 'member':
                    $conditions[] = '(' . $member . ')';
                    break;

                case 'active_member':
                    $conditions[] = '(' . $member . " AND ((contacts.expiration_date >= CURRENT_DATE()) OR (contacts.expiration_date = '0000-00-00') OR (contacts.expiration_date IS NULL)))";
                    break;

                case 'expired_member':
                    $conditions[] = '(' . $member . " AND (contacts.expiration_date < CURRENT_DATE()) AND (contacts.expiration_date != '0000-00-00') AND (contacts.expiration_date IS NOT NULL))";
                    break;

                case 'unregistered_member':
                    $conditions[] = "((contact_user.user_contact IS NULL) AND (contacts.member_id != '') AND ((contacts.expiration_date >= CURRENT_DATE()) OR (contacts.expiration_date = '0000-00-00')))";
                    break;

                case 'non_member':
                    $conditions[] = "((contacts.member_id = '') OR (contacts.member_id IS NULL))";
                    break;
            }
        }

        // A date that is no real date is left out (the screen marks the
        // box): handed to the query as it was, MySQL refused the comparison
        // and the list and its export failed.
        $expiration = pg_date_input_iso(pg_contact_list_value($state, 'expiration_date'));

        if ($expiration !== '') {
            $conditions[] = '(contacts.expiration_date = ?)';
            $params[] = $expiration;
        }

        $group_condition = pg_contact_list_groups_sql(count($group_params), $checked_none, $few);
    }

    // Last, after what the contact's own row answers.
    if ($group_condition !== '') {
        $conditions[] = $group_condition;
        $params = array_merge($params, $group_params);
    }

    $sort = pg_contact_list_sort($filter);

    // No join here picks a contact, so a read of ids leaves out the ones its
    // condition does not name (pg_list_table_joined()).
    $tables = 'contacts' . $view['join'];
    $joins = array(
        'contact_user' => 'LEFT JOIN user AS contact_user ON contacts.id = contact_user.user_contact',
        'last_modified_user' => 'LEFT JOIN user AS last_modified_user ON contacts.user = last_modified_user.user_id',
    );
    $condition = implode(' AND ', $conditions);

    // 'tables', 'joins' and 'condition' are the same pieces without their
    // keywords, as the list table driver takes them (pg_contact_list_source()).
    return array(
        'from' => 'FROM ' . pg_list_table_joined($tables, $joins),
        'from_ids' => 'FROM ' . pg_list_table_joined($tables, $joins, $condition),
        'where' => ($condition !== '') ? 'WHERE ' . $condition : '',
        'tables' => $tables,
        'joins' => $joins,
        'condition' => $condition,
        'params' => $params,
        'advanced' => $advanced,
        'group_filter' => $group_filter,
        'heading' => $view['heading'],
        'subheading' => $view['subheading'],
        'membership_label' => $view['membership_label'],
        'duplicates' => $view['duplicates'],
    ) + $sort;
}

/**
 * The condition of contacts in any of so many groups, or in no group: a set
 * of ids, never a join. A join gave a contact one row per group, and the
 * count, the sort and the grouping then ran over all of them. Pure.
 *
 * Where the view or a typed word leaves few contacts ($few), each of those is asked for
 * its own groups: the server cannot tell how few they are and built the set
 * of every member first.
 *
 * @param int  $groups how many group ids are bound
 * @param bool $none   whether the contacts in no group belong to it
 * @param bool $few    whether the other conditions leave few contacts
 * @return string
 */
function pg_contact_list_groups_sql($groups, $none, $few = false)
{
    $conditions = array();

    if ($few) {
        $member = 'SELECT 1 FROM contacts_contact_groups_xref WHERE (contacts_contact_groups_xref.contact_id = contacts.id)';

        // One value, not EXISTS: MySQL makes a set of an EXISTS again.
        if ($groups > 0) {
            $conditions[] = '((' . $member . ' AND (contacts_contact_groups_xref.contact_group_id IN (' . implode(', ', array_fill(0, (int) $groups, '?')) . ')) LIMIT 1) = 1)';
        }

        if ($none) {
            $conditions[] = '(NOT EXISTS (' . $member . '))';
        }

        return $conditions ? '(' . implode(' OR ', $conditions) . ')' : '(0 = 1)';
    }

    if ($groups > 0) {
        $conditions[] = '(contacts.id IN (SELECT contacts_contact_groups_xref.contact_id FROM contacts_contact_groups_xref WHERE contacts_contact_groups_xref.contact_group_id IN (' . implode(', ', array_fill(0, (int) $groups, '?')) . ')))';
    }

    if ($none) {
        // contact_id is never NULL, so NOT IN leaves nobody out.
        $conditions[] = '(contacts.id NOT IN (SELECT contacts_contact_groups_xref.contact_id FROM contacts_contact_groups_xref))';
    }

    return $conditions ? '(' . implode(' OR ', $conditions) . ')' : '(0 = 1)';
}

/**
 * The view's sort columns, its kept sort and the ORDER BY. The duplicates
 * view is always listed by e-mail address; the sort kept for the other
 * views is left as it is.
 *
 * @param string $filter
 * @return array array('sort_columns', 'sort_default', 'sort_levels', 'order_by')
 */
function pg_contact_list_sort($filter)
{
    $prefix = pg_contact_list_address_prefix($filter);
    $sort_columns = array(
        'first_name' => lang('First Name'),
        'last_name'  => lang('Last Name'),
        'company'    => lang('Company'),
    );

    // What each sort code orders by. Only codes pg_list_state() let through
    // reach pg_list_order_by(), and it writes nothing but these.
    $sort_sql = array(
        'first_name'    => 'contacts.first_name',
        'last_name'     => 'contacts.last_name',
        'company'       => 'contacts.company',
        'email'         => 'contacts.email_address',
        'last_modified' => 'contacts.timestamp',
    );

    if ($prefix === '') {
        $sort_columns['email'] = lang('Email');
        $sort_columns['user'] = lang('User');
        $sort_columns['opt_in'] = lang('Opt-In');
        $sort_sql['user'] = 'contact_user.user_username';
        $sort_sql['opt_in'] = 'contacts.opt_in';

        foreach (pg_contact_list_phone_columns() as $column => $spec) {
            $sort_columns[$column] = $spec['heading'];
            $sort_sql[$column] = $spec['sort'];
        }
    } else {
        $sort_columns['address'] = lang('Address') . ' 1';
        $sort_columns['address_2'] = lang('Address') . ' 2';
        $sort_sql['address'] = 'contacts.' . $prefix . 'address_1';
        $sort_sql['address_2'] = 'contacts.' . $prefix . 'address_2';
        $sort_columns['city'] = lang('City');
        $sort_columns['state'] = lang('State');
        $sort_columns['zip_code'] = lang('Zip Code');
        $sort_columns['country'] = lang('Country');

        foreach (array('city', 'state', 'zip_code', 'country') as $column) {
            $sort_sql[$column] = 'contacts.' . $prefix . $column;
        }
    }

    $sort_columns['last_modified'] = lang('Last Modified');
    $sort_default = array('sort' => 'last_modified', 'order' => 'desc');

    if ($filter == 'hot_contacts') {
        // The highest score first, the latest visit next; the sort kept for
        // the other views is not this view's.
        $sort_columns = array('score' => lang('Score'), 'last_visit' => lang('Last visit'), 'last_name' => lang('Last Name'));
        $sort_sql = array('score' => 'contact_scores.interest', 'last_visit' => 'contact_scores.last_visit_at', 'last_name' => 'contacts.last_name');
        $sort_default = array('sort' => 'score', 'order' => 'desc');
        $sort_levels = array($sort_default, array('sort' => 'last_visit', 'order' => 'desc'));
    } elseif ($filter == 'all_duplicate_contacts') {
        // The groups together (pg_contact_list_duplicates_order()).
        $sort_sql['same'] = 'contacts.email_address';
        $sort_levels = array(array('sort' => 'same', 'order' => 'asc'));
    } else {
        // pg_list_state() reads a sort from the request only on the screen;
        // the action's JSON body never fills $_REQUEST.
        $sort_levels = pg_list_state('view_contacts', $sort_columns, $sort_default)['sorts'];
    }

    // The id last keeps the pages from overlapping.
    return array(
        'sort_columns' => $sort_columns,
        'sort_default' => $sort_default,
        'sort_levels' => $sort_levels,
        'order_by' => pg_list_order_by($sort_levels, $sort_sql) . ', contacts.id asc',
    );
}

/**
 * The search box's columns: the row's text columns. The contact groups
 * count only when the list shows them, and only the groups the user may
 * edit, as the cell shows.
 *
 * @param string $filter
 * @param bool   $shows_groups
 * @param array  $groups pg_contact_list_groups()'s answer
 * @return array columns for pg_list_search_where()
 */
function pg_contact_list_search_columns($filter, $shows_groups, $groups)
{
    // The users whose name has the word are read once, as a set: joined, the
    // list had to be grouped again and each contact looked up two users.
    $columns = array_merge(pg_name_search_columns(array('contacts.first_name', 'contacts.last_name', 'contacts.company')), array(
        pg_name_search_column('search_editor.user_username', 'contacts.user IN (SELECT search_editor.user_id FROM user AS search_editor WHERE (search_editor.user_id > 0)')));
    $prefix = pg_contact_list_address_prefix($filter);

    if ($prefix === '') {
        $columns = array_merge($columns, array('contacts.email_address', 'contacts.business_phone', 'contacts.home_phone', 'contacts.mobile_phone',
            pg_name_search_column('search_account.user_username', 'contacts.id IN (SELECT search_account.user_contact FROM user AS search_account WHERE (search_account.user_contact > 0)')));

        foreach (array('business_phone', 'home_phone', 'mobile_phone') as $column) {
            $columns[] = pg_phone_search_column('contacts.' . $column);
        }
    } else {
        foreach (array('address_1', 'address_2', 'city', 'state', 'zip_code', 'country') as $column) {
            $columns[] = 'contacts.' . $prefix . $column;
        }
    }

    if ($shows_groups && $groups) {
        $ids = implode(', ', array_map('intval', array_column($groups, 'id')));
        // The members of the groups whose name has the word, read once: the
        // names joined into one text were read again for every contact and
        // every spelling of the word.
        $columns[] = array('expr' => 'search_group.name', 'in' => 'contacts.id IN (SELECT search_xref.contact_id FROM contact_groups AS search_group'
            . ' INNER JOIN contacts_contact_groups_xref AS search_xref ON search_xref.contact_group_id = search_group.id'
            . ' WHERE (search_group.id IN (' . $ids . '))');
    }

    return $columns;
}

/**
 * The SELECT list of a list row; with the scores, the interest score of
 * the joined contact_scores row (pg_contact_list_source()).
 *
 * @param string $filter
 * @param bool   $scores whether the list shows the Score column
 * @return string
 */
function pg_contact_list_select($filter, $scores = false)
{
    $select = 'contacts.image, contacts.file_id, contacts.id, contacts.first_name, contacts.last_name, contacts.company,
        contacts.business_phone, contacts.home_phone, contacts.mobile_phone, contacts.email_address, contacts.business_country, contacts.opt_in, ';
    $prefix = pg_contact_list_address_prefix($filter);

    if ($prefix !== '') {
        foreach (array('address_1', 'address_2', 'city', 'state', 'country', 'zip_code') as $column) {
            $select .= 'contacts.' . $prefix . $column . ' as ' . $column . ', ';
        }
    } elseif ($filter == 'all_duplicate_contacts') {
        foreach (array('business_', 'home_') as $kind) {
            foreach (array('address_1', 'address_2', 'city', 'state', 'country', 'zip_code') as $column) {
                // The work country is read above, for the name.
                $select .= ($kind . $column === 'business_country') ? '' : 'contacts.' . $kind . $column . ', ';
            }
        }
    }

    return $select . 'last_modified_user.user_username as last_modified_username,
        contact_user.user_id as user_id,
        contact_user.user_username as user_username,
        contact_user.user_role as user_role,
        contacts.timestamp' . ($scores ? ',
        contact_scores.interest as lead_interest' : '') . (($filter == 'hot_contacts') ? ',
        contact_scores.reasons as lead_reasons,
        contact_scores.last_visit_at as lead_last_visit' : '');
}

/**
 * The contacts list's columns for the list table driver, in the order the
 * table shows them, each with the SQL it sorts by (the sort codes the
 * screen kept before, so a kept sort still applies). The picture comes
 * first: it is the link to the editor. The address views show the address
 * instead of the phones, e-mail, user and opt-in; the duplicates view leads
 * with the e-mail address and what the contact shares with another one, and
 * always shows the groups.
 *
 * The main views can show the interest score ("Score"), hidden until the
 * user turns it on in the columns menu.
 *
 * @param string $filter       pg_contact_list_filter_name()'s answer
 * @param bool   $shows_groups whether the groups are shown (the toggle)
 * @param bool   $scores       whether the list reads the scores (pg_contact_list_shows_scores())
 * @return array key => spec, as pg_list_table_columns() takes them
 */
function pg_contact_list_columns($filter, $shows_groups, $scores = false)
{
    $prefix = pg_contact_list_address_prefix($filter);
    $duplicates = ($filter == 'all_duplicate_contacts');

    $columns = array('picture' => array('heading' => lang('Image'), 'width' => '5rem', 'kind' => 'image'));

    if ($filter == 'hot_contacts') {
        return pg_contact_list_hot_columns($columns, $shows_groups, pg_contact_list_workspace_on());
    }

    if ($duplicates) {
        $columns['email'] = array('heading' => lang('Email'), 'width' => '14rem', 'sort' => 'contacts.email_address');
        $columns['same'] = array('heading' => lang('Shared with another contact'), 'width' => '15rem', 'sort' => 'contacts.email_address');
    }

    $columns['first_name'] = array('heading' => lang('First Name'), 'width' => '10rem', 'sort' => 'contacts.first_name');
    $columns['last_name'] = array('heading' => lang('Last Name'), 'width' => '10rem', 'sort' => 'contacts.last_name');
    $columns['company'] = array('heading' => lang('Company'), 'width' => '12rem', 'sort' => 'contacts.company');

    if ($duplicates) {
        $columns['address'] = array('heading' => lang('Address'), 'width' => '16rem');
        $columns += pg_contact_list_phone_columns();
        $columns['user'] = array('heading' => lang('User'), 'width' => '9rem', 'sort' => 'contact_user.user_username');
    } elseif ($prefix !== '') {
        $columns['address'] = array('heading' => lang('Address') . ' 1', 'width' => '14rem', 'sort' => 'contacts.' . $prefix . 'address_1');
        $columns['address_2'] = array('heading' => lang('Address') . ' 2', 'width' => '12rem', 'sort' => 'contacts.' . $prefix . 'address_2');
        $columns['city'] = array('heading' => lang('City'), 'width' => '9rem', 'sort' => 'contacts.' . $prefix . 'city');
        $columns['state'] = array('heading' => lang('State'), 'width' => '8rem', 'sort' => 'contacts.' . $prefix . 'state');
        $columns['zip_code'] = array('heading' => lang('Zip Code'), 'width' => '7rem', 'sort' => 'contacts.' . $prefix . 'zip_code');
        $columns['country'] = array('heading' => lang('Country'), 'width' => '8rem', 'sort' => 'contacts.' . $prefix . 'country');
    } else {
        $columns += pg_contact_list_phone_columns();
        $columns['email'] = array('heading' => lang('Email'), 'width' => '14rem', 'sort' => 'contacts.email_address');
        $columns['user'] = array('heading' => lang('User'), 'width' => '9rem', 'sort' => 'contact_user.user_username');
        $columns['opt_in'] = array('heading' => lang('Opt-In'), 'kind' => 'check', 'sort' => 'contacts.opt_in');

        if ($scores) {
            $columns['score'] = array('heading' => lang('Score'), 'width' => '7rem', 'kind' => 'number', 'sort' => 'contact_scores.interest', 'hidden' => true);
        }
    }

    if ($shows_groups || $duplicates) {
        $columns['groups'] = array('heading' => lang('Contact Groups'), 'width' => '12rem');
    }

    $columns['last_modified'] = array('heading' => lang('Last Modified'), 'width' => '10rem', 'kind' => 'date', 'sort' => 'contacts.timestamp');
    $columns['actions'] = array('heading' => lang('Action'), 'width' => '5.5rem', 'kind' => 'actions');

    return $columns;
}

/**
 * The Hot Contacts view's columns: the contact, the score, the strongest
 * reason, the last visit, who follows the contact up (with the Workspace
 * on) and the row's actions (Open, Remind me).
 *
 * @param array $columns      the picture column
 * @param bool  $shows_groups whether the groups are shown (the toggle)
 * @param bool  $followed     whether "Followed by" is shown (the Workspace is on)
 * @return array key => spec
 */
function pg_contact_list_hot_columns(array $columns, $shows_groups, $followed = false)
{
    $columns['contact'] = array('heading' => lang('Contact'), 'width' => '16rem', 'sort' => 'contacts.last_name');
    $columns['score'] = array('heading' => lang('Score'), 'width' => '7rem', 'kind' => 'number', 'sort' => 'contact_scores.interest');
    $columns['reason'] = array('heading' => lang('Why'), 'width' => '16rem');
    $columns['last_visit'] = array('heading' => lang('Last visit'), 'width' => '10rem', 'kind' => 'date', 'sort' => 'contact_scores.last_visit_at');

    // Not sortable: the people come from Workspace tasks, read after the page.
    if ($followed) {
        $columns['followed_by'] = array('heading' => lang('Followed by'), 'width' => '12rem');
    }

    if ($shows_groups) {
        $columns['groups'] = array('heading' => lang('Contact Groups'), 'width' => '12rem');
    }

    $columns['actions'] = array('heading' => lang('Action'), 'width' => '14rem', 'kind' => 'actions');

    return $columns;
}

/**
 * The strongest reason of a contact_scores.reasons text, as the Interest
 * card says it: the interest reason with the most points, else the fit
 * reason with the most. '' when none is known. Pure but for lang().
 *
 * @param mixed $reasons contact_scores.reasons ({interest: [...], fit: [...]})
 * @return string
 */
function pg_contact_list_hot_reason($reasons)
{
    $reasons = json_decode((string) $reasons, true);

    foreach (array('interest', 'fit') as $part) {
        $list = (is_array($reasons) && isset($reasons[$part]) && is_array($reasons[$part])) ? $reasons[$part] : array();

        usort($list, function ($a, $b) {
            return ((float) ($b['points'] ?? 0)) <=> ((float) ($a['points'] ?? 0));
        });

        foreach ($list as $reason) {
            $text = is_array($reason) ? pg_lead_score_reason_text((string) ($reason['kind'] ?? '')) : '';

            if ($text !== '') {
                return $text;
            }
        }
    }

    return '';
}

/**
 * The line the Hot Contacts view shows with no row: nobody is hot, and for a
 * user who may change it, where the threshold is set.
 *
 * @param bool $settings whether the viewer may open Site Settings (role < 3)
 * @return string HTML
 */
function pg_contact_list_hot_empty($settings)
{
    return h(lang('No contact is hot today.'))
        . ($settings ? ' <a class="pg-link-secondary" href="settings_privacy.php#pgset-interest-score">' . h(lang('Change when a contact is hot')) . '</a>' : '');
}

/**
 * One row of the Hot Contacts view: the picture and the name open the
 * contact; Open and Remind me are quiet small buttons. Remind me is offered
 * only to a member of the Workspace team (pg_contact_list_hot_remind()).
 *
 * @param array  $contact a row of pg_contact_list_select()
 * @param string $filter
 * @param string $picture the picture's markup
 * @param string $group_names the contact's groups, escaped
 * @param bool   $remind  whether Remind me is offered
 * @return array array('id', 'class', 'cells')
 */
function pg_contact_list_hot_row($contact, $filter, $picture, $group_names, $remind)
{
    $id = (int) $contact['id'];
    $list_url = OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_contacts.php?filter=' . $filter;
    $edit_url = h('edit_contact.php?id=' . $id . '&send_to=' . urlencode($list_url));
    $name = pg_contact_list_row_name($contact);
    $company = (trim((string) ($contact['first_name'] . $contact['last_name'])) !== '') ? (string) $contact['company'] : '';
    $settings = pg_lead_settings();
    $visit = (int) ($contact['lead_last_visit'] ?? 0);

    $actions = '<a class="pg-button pg-button-quiet pg-button-sm" href="' . $edit_url . '">' . h(lang('Open it')) . '</a>';

    if ($remind) {
        $actions .= ' <button type="button" class="pg-button pg-button-quiet pg-button-sm" data-pg-remind="' . $id . '" data-pg-remind-name="' . h($name) . '"><i class="bi bi-alarm" aria-hidden="true"></i> ' . h(lang('Remind me')) . '</button>';
    }

    $actions .= ' ' . pg_list_row_ask_menu();

    return array('id' => (string) $id, 'class' => '', 'cells' => pg_list_cells_export(array(
        // The Contact column says the name; the card needs a heading only
        // where that column is empty.
        'picture' => pg_list_cell(pg_contact_list_edit_link($id, pg_contact_list_card_name($contact), $list_url, $picture, $name === ''), 'align-middle text-start'),
        'contact' => pg_list_cell('<a class="pg-link-secondary" href="' . $edit_url . '">' . h($name) . '</a>'
            . (($company !== '') ? '<div class="fg-secondary small">' . h($company) . '</div>' : ''), 'align-middle'),
        'score' => pg_list_cell(pg_lead_score_list_cell($contact['lead_interest'] ?? null, $settings['threshold']), 'align-middle text-end'),
        'reason' => pg_list_cell(h(pg_contact_list_hot_reason($contact['lead_reasons'] ?? '')), 'align-middle'),
        'last_visit' => pg_list_cell(($visit > 0) ? pg_list_when($visit, '') : '', 'align-middle'),
        'followed_by' => pg_list_cell((string) ($contact['followed_by_cell'] ?? ''), 'align-middle'),
        'groups' => pg_list_cell($group_names),
        'actions' => pg_list_cell($actions, 'align-middle text-nowrap action-buttons'),
    ), pg_contact_list_export_figures($contact)), 'ref' => pg_list_table_ref('contact', $id, $name, 'bi-person-vcard'));
}

/**
 * Whether the Hot Contacts view offers Remind me to this user: a follow-up
 * is a Workspace task (includes/workspace/followups.php), so only with the
 * Workspace on and the user a member of its team.
 *
 * @param array $user
 * @return bool
 */
function pg_contact_list_hot_remind($user)
{
    static $answer = array();
    $key = (int) ($user['id'] ?? 0);

    if (isset($answer[$key])) {
        return $answer[$key];
    }

    $answer[$key] = false;

    if (pg_contact_list_workspace_on() && function_exists('ws_contact_followup_open')) {
        $viewer = ws_viewer($user);
        $answer[$key] = !empty($viewer['member']) && !empty($viewer['contacts']);
    }

    return $answer[$key];
}

/**
 * Whether the Workspace is on, its functions loaded: the Hot Contacts view's
 * Remind me and "Followed by" read its tasks.
 *
 * @return bool
 */
function pg_contact_list_workspace_on()
{
    if (!defined('WORKSPACE_ENABLED') || !WORKSPACE_ENABLED || !is_file(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php')) {
        return false;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');

    return function_exists('ws_enabled') && ws_enabled();
}

/**
 * The people following each of these contacts up: those holding an open
 * task (todo, doing, waiting) tagged with the contact, the tasks Remind me
 * opens. One query for the whole page, never one a row. Nothing with the
 * Workspace off.
 *
 * @param int[] $contact_ids
 * @param bool  $workspace_on pg_contact_list_workspace_on()
 * @return array contact id => user ids (pg_contact_list_followers_map())
 */
function pg_contact_list_followers(array $contact_ids, $workspace_on)
{
    $ids = array_values(array_unique(array_filter(array_map('intval', $contact_ids))));

    if (!$workspace_on || empty($ids)) {
        return array();
    }

    $rows = db_items("SELECT r.ref_id AS contact_id, a.user_id, t.status
        FROM ws_refs AS r
        INNER JOIN ws_tasks AS t ON t.id = r.source_id
        INNER JOIN ws_task_assignees AS a ON a.task_id = t.id
        WHERE r.source_type = 'task' AND r.ref_type = 'contact'
            AND r.ref_id IN (" . implode(',', $ids) . ")
            AND t.status IN ('todo', 'doing', 'waiting') AND " . ws_task_live_sql('t') . "
        ORDER BY t.id ASC");

    return pg_contact_list_followers_map(is_array($rows) ? $rows : array());
}

/**
 * Lays the follow-up rows out by contact: each person once, in the order
 * their first open task came; a done or cancelled task is left out. Pure.
 *
 * @param array $rows contact_id, user_id, status
 * @return array contact id => user ids
 */
function pg_contact_list_followers_map(array $rows)
{
    $map = array();

    foreach ($rows as $row) {
        $contact_id = (int) ($row['contact_id'] ?? 0);
        $user_id = (int) ($row['user_id'] ?? 0);

        if (($contact_id <= 0) || ($user_id <= 0) || !in_array((string) ($row['status'] ?? ''), array('todo', 'doing', 'waiting'), true)) {
            continue;
        }

        if (!isset($map[$contact_id]) || !in_array($user_id, $map[$contact_id], true)) {
            $map[$contact_id][] = $user_id;
        }
    }

    return $map;
}

/**
 * The "Followed by" cell: up to two people as chips (the reader as "You",
 * first), then "+N" for the rest; '' when nobody follows the contact up.
 * Pure but for lang().
 *
 * @param int[] $user_ids  pg_contact_list_followers_map()'s list for the contact
 * @param array $people    user id => brief (ws_people(): name, initials, tone)
 * @param int   $viewer_id the reader
 * @return string HTML
 */
function pg_contact_list_followed_cell(array $user_ids, array $people, $viewer_id)
{
    $ids = array_values(array_unique(array_map('intval', $user_ids)));

    if (empty($ids)) {
        return '';
    }

    $mine = array_search((int) $viewer_id, $ids, true);

    if ($mine !== false) {
        unset($ids[$mine]);
        array_unshift($ids, (int) $viewer_id);
    }

    $tones = array('', ' pg-initials-2', ' pg-initials-3');
    $html = '';

    foreach (array_slice($ids, 0, 2) as $user_id) {
        $person = $people[$user_id] ?? array();
        $name = ($user_id == (int) $viewer_id) ? lang('You') : (string) ($person['name'] ?? lang('Former member'));
        $initials = (string) ($person['initials'] ?? '?');
        $tone = $tones[abs((int) ($person['tone'] ?? 0)) % 3];

        $html .= '<span class="d-inline-flex align-items-center gap-2 text-nowrap">'
            . '<span class="pg-initials' . $tone . '" aria-hidden="true">' . h($initials) . '</span>'
            . '<span>' . h($name) . '</span></span>';
    }

    if (count($ids) > 2) {
        $html .= '<span class="pg-text-meta text-nowrap">+' . (count($ids) - 2) . '</span>';
    }

    // The chips wrap inside the column rather than run past its edge.
    return '<span class="d-flex flex-wrap align-items-center gap-2">' . $html . '</span>';
}

/**
 * The dialog Remind me opens on the Hot Contacts view, and its script
 * (assets/js/pg_hot_contacts.js): what to follow up on (optional), the day
 * (a week ahead), the time (optional, else the day's reminder time). The
 * save asks the Workspace action ws_contact_followup.
 *
 * @return string HTML
 */
function pg_contact_list_hot_remind_dialog()
{
    $path = OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY;

    return '
<dialog class="dialog pg-dialog-centered" id="hot_remind_dialog" aria-labelledby="hot_remind_title"'
        . ' data-pg-done="' . h(lang('Reminder set: {1}, {2}')) . '" data-pg-failed="' . h(lang('The reminder could not be set.')) . '">
    <form class="d-flex flex-column" id="hot_remind_form" novalidate>
        <div class="dialog-header">
            <h5 class="dialog-title" id="hot_remind_title"><i class="bi bi-alarm me-3" aria-hidden="true"></i>' . h(lang('Remind me')) . '</h5>
            <button type="button" class="btn-close" data-bs-dismiss="dialog" aria-label="' . h(lang('Close')) . '"></button>
        </div>
        <div class="dialog-body">
            <p class="pg-card-sub mb-5" id="hot_remind_who"></p>
            <input type="hidden" name="contact_id" value="">
            <div class="mb-5">
                <label class="pg-field-label" for="hot_remind_what">' . h(lang('What to follow up on')) . '</label>
                <input type="text" class="form-control" id="hot_remind_what" name="title" maxlength="255" placeholder="' . h(lang('Follow up a hot contact')) . '">
            </div>
            <div class="d-flex flex-wrap gap-5">
                <div>
                    <label class="pg-field-label" for="hot_remind_day">' . h(lang('Day')) . '</label>
                    <input type="text" class="form-control" id="hot_remind_day" name="due_date" data-pg-date required value="' . h(date('Y-m-d', strtotime('+7 days'))) . '">
                </div>
                <div>
                    <label class="pg-field-label" for="hot_remind_time">' . h(lang('Time')) . '</label>
                    <input type="text" class="form-control" id="hot_remind_time" name="due_time" data-pg-time value="">
                </div>
            </div>
            <p class="form-text mb-0 mt-3">' . h(lang('A task for you in the Workspace, reminded on that day.')) . '</p>
            <p class="fg-danger mb-0 mt-3" id="hot_remind_error" role="alert" hidden></p>
        </div>
        <div class="dialog-footer">
            <button type="button" class="pg-button pg-button-quiet" data-bs-dismiss="dialog">' . h(lang('Cancel')) . '</button>
            <button type="submit" class="pg-button pg-button-fill">' . h(lang('Set the reminder')) . '</button>
        </div>
    </form>
</dialog>
' . get_date_picker_format() . pg_fields_script() . '
<script src="' . $path . '/assets/js/workspace_send_key.js?v=' . (int) @filemtime(PG_FUNCTIONS_DIR . '/assets/js/workspace_send_key.js') . '" defer></script>
<script src="' . $path . '/assets/js/pg_hot_contacts.js?v=' . (int) @filemtime(PG_FUNCTIONS_DIR . '/assets/js/pg_hot_contacts.js') . '" defer></script>';
}

/**
 * A phone number's cell: the number calls itself, as an e-mail address in
 * this list opens a message. Text without a number stays text.
 *
 * @param string $number
 * @return array pg_list_cell()
 */
function pg_contact_list_phone_cell($number)
{
    return pg_list_cell(pg_phone_call_link($number));
}

/**
 * The three phone columns, one value each, so each changes in place.
 *
 * @return array key => spec
 */
function pg_contact_list_phone_columns()
{
    return array(
        'business_phone' => array('heading' => lang('Business Phone'), 'width' => '10rem', 'sort' => 'contacts.business_phone'),
        'home_phone' => array('heading' => lang('Home Phone'), 'width' => '10rem', 'sort' => 'contacts.home_phone'),
        'mobile_phone' => array('heading' => lang('Mobile Phone'), 'width' => '10rem', 'sort' => 'contacts.mobile_phone'),
    );
}

/**
 * Whether the list reads the interest scores: the main views (not an
 * address view, not the duplicates), once the visitor journey's tables are
 * in place.
 *
 * @param string $filter
 * @return bool
 */
function pg_contact_list_shows_scores($filter)
{
    return ($filter != 'all_duplicate_contacts') && (pg_contact_list_address_prefix($filter) === '')
        && function_exists('pg_schema_has') && pg_schema_has('contact_scores', 'interest');
}

/**
 * Whether the list shows the contact groups: the toggle kept in the
 * session; the duplicates view always does.
 *
 * @param string $filter
 * @return bool
 */
function pg_contact_list_shows_groups($filter)
{
    return ($filter == 'all_duplicate_contacts') || (($_SESSION['software']['view_contacts']['show_contact_groups'] ?? false) == true);
}

/**
 * The contacts list as the list table driver's source
 * (includes/fn/list_table.php), for the screen, the rows action and the
 * selected-row actions (edit_contacts.php) alike. It is the screen's gate
 * too (validate_contacts_access()). The filters are the ones the page was
 * drawn with, named by 'list_tab' (includes/fn/list_tab.php), else the ones
 * the screen kept in the session; the duplicates view is ordered in PHP, so
 * its rows are printed at once and sorted in the browser. The screen asks it
 * a page at a time (pg_contact_duplicates_page()), told back in
 * 'duplicates_page'; without a page the source reads the whole view.
 *
 * @param array $user   the signed-in user
 * @param array $params the list's parameters: 'filter' (the view),
 *                      'list_tab' (the key of the page's filters),
 *                      'duplicates_page' (from 1)
 * @return array|null pg_list_table_source(), or null when the user may not
 *                    open the list or this view
 */
function pg_contact_list_source($user, $params)
{
    if (!is_array($user) || (validate_contacts_access($user, true) != true)) {
        return null;
    }

    $filter = pg_contact_list_filter_name((is_array($params) && isset($params['filter']) && is_string($params['filter'])) ? $params['filter'] : '');

    if (!pg_contact_list_view_allowed($user, $filter)) {
        return null;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/list_tab.php');

    $tab = pg_list_tab_state('view_contacts', $params['list_tab'] ?? '');
    $page = (int) (is_scalar($params['duplicates_page'] ?? null) ? $params['duplicates_page'] : 0);

    if ($tab === null) {
        return pg_contact_list_kept_source($user, $filter, $page);
    }

    // The filters picked last, maybe in another tab, stay the kept ones.
    $kept = $_SESSION['software']['view_contacts'] ?? array();
    $_SESSION['software']['view_contacts'] = $tab;

    try {
        return pg_contact_list_kept_source($user, $filter, $page);
    } finally {
        $_SESSION['software']['view_contacts'] = $kept;
    }
}

/**
 * The list's source by the filters in the session, for a user who may open
 * the view (pg_contact_list_source()).
 *
 * @param array  $user   the signed-in user
 * @param string $filter pg_contact_list_filter_name()'s answer
 * @param int    $page   the duplicates view's page, 0 for the whole view
 * @return array pg_list_table_source(); with a page also 'duplicates_page'
 */
function pg_contact_list_kept_source($user, $filter, $page = 0)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/list_table.php');

    $groups = pg_contact_list_groups($user);
    $whole = pg_contact_list_prepare($user, $groups);
    $list = pg_contact_list_filter($user, $filter, $groups, $whole);
    $shows_groups = pg_contact_list_shows_groups($filter);
    $duplicates = ($filter == 'all_duplicate_contacts');
    $quick_edit = pg_contact_quick_edit_columns($filter, pg_contact_quick_group_options($user));
    $scores = pg_contact_list_shows_scores($filter);
    $list_tab = pg_list_tab_keep('view_contacts', (array) $_SESSION['software']['view_contacts']);

    if ($scores || ($filter == 'hot_contacts')) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/lead_score.php');
    }

    $shown = null;

    // Thousands of rows printed at once take more memory than the page has.
    if ($duplicates && ($page > 0)) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/contact_duplicates.php');
        $shown = pg_contact_duplicates_page($list['duplicates'], $page);
    }

    if ($shown && $shown['ids']) {
        $list['condition'] .= ' AND (contacts.id IN (' . implode(',', $shown['ids']) . '))';
    }

    return array('duplicates_page' => $shown) + pg_list_table_source(array(
        'list' => 'view_contacts',
        'records' => 'contact',
        'columns' => pg_contact_list_editable_columns(pg_contact_list_columns($filter, $shows_groups, $scores), $quick_edit),
        // One scores row a contact at most (its key), so the join adds no row.
        // The hot view joins the scores itself (pg_contact_list_view()).
        'from' => $list['tables'],
        // The suppressed view starts from the bounce list, never from the dates.
        'index_sort' => ($filter == 'suppressed') ? '' : 'last_modified',
        'joins' => $list['joins'] + (($scores && ($filter != 'hot_contacts')) ? array(
            'contact_scores' => 'LEFT JOIN contact_scores ON contact_scores.contact_id = contacts.id') : array()),
        'where' => $list['condition'],
        'params' => $list['params'],
        'id' => 'contacts.id',
        'id_order' => 'asc',
        'select' => pg_contact_list_select($filter, $scores),
        // Two users may name the same contact.
        'group' => true,
        'search' => array('columns' => pg_contact_list_search_columns($filter, $shows_groups, $groups), 'labels' => array()),
        'levels' => $list['sort_levels'],
        'rows' => function ($records) use ($user, $filter, $groups, $shows_groups, $duplicates, $list) {
            return pg_contact_list_rows($user, $filter, $groups, $shows_groups, $duplicates ? pg_contact_list_duplicates_order($records, $list['duplicates']) : $records);
        },
        'all' => $duplicates,
        'empty' => pg_contact_list_empty_text($filter, db_value("SELECT id FROM contacts LIMIT 1") !== null, (int) $user['role'] < 3),
        'params_out' => array('filter' => $filter, 'list_tab' => $list_tab),
        // The cells that change in place (pg_contact_quick_edit_columns()),
        // written by the list's own screen with the contact screen's checks. The
        // address names the filters, for the row the answer draws again.
        'edit' => array('url' => 'view_contacts.php?filter=' . rawurlencode($filter) . '&list_tab=' . rawurlencode($list_tab), 'columns' => $quick_edit),
    ));
}

/**
 * The list's columns with each one a quick edit field writes marked
 * editable, by the field's input. Without the mark the driver offers no
 * quick edit (pg_list_table_edit_spec()). Pure.
 *
 * @param array $columns    pg_contact_list_columns()
 * @param array $quick_edit pg_contact_quick_edit_columns()
 * @return array
 */
function pg_contact_list_editable_columns(array $columns, array $quick_edit)
{
    foreach ($quick_edit as $field => $definition) {
        if (isset($columns[$field])) {
            $columns[$field]['editable'] = (string) $definition['type'];
        }
    }

    return $columns;
}

/**
 * The contacts a selected-row action acts on: the selection the list table
 * driver posted (JSON), read with the list's own query and rights. A
 * selection of ids is read in the view the list showed, sent beside it; a
 * condition carries its view itself.
 *
 * @param array $user        the signed-in user
 * @param mixed $selection   the posted selection, JSON
 *                           (pg_list_table_selection_parse())
 * @param mixed $list_params the posted list parameters, JSON ('filter')
 * @return array|false|null contact ids (empty when nothing or nothing
 *                          reachable was selected), false when the query
 *                          failed, null when the selection holds more than
 *                          10,000 contacts
 */
function pg_contact_list_selected_ids($user, $selection, $list_params)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/list_table.php');

    $selection = pg_list_table_selection_parse(is_string($selection) ? json_decode($selection, true) : null, time());

    if ($selection === null) {
        return array();
    }

    $params = ($selection['mode'] === 'condition') ? $selection['params'] : json_decode(is_string($list_params) ? $list_params : '', true);
    $source = pg_contact_list_source($user, is_array($params) ? $params : array());

    if ($source === null) {
        return array();
    }

    $selected = pg_list_table_selected_ids($source, $selection);

    if ($selected === false) {
        return false;
    }

    return $selected['more'] ? null : $selected['ids'];
}

/**
 * The link that opens a contact's editor: the picture, named after the
 * contact, followed by a double-click or Enter on the row (data-pg-open).
 * The editor returns to the list's view.
 *
 * @param int    $id
 * @param string $name     the contact's name (pg_contact_list_card_name()), unescaped
 * @param string $list_url the list's address with its view
 * @param string $picture  the picture's markup
 * @param bool   $heading  whether the name stands beside the picture below
 *                         768 px, where a card may show no other word of it
 * @return string
 */
function pg_contact_list_edit_link($id, $name, $list_url, $picture, $heading = false)
{
    if ($heading) {
        $picture = '<span class="flex-shrink-0">' . $picture . '</span><span class="md:d-none">' . h($name) . '</span>';
    }

    return '<a class="' . ($heading ? 'd-inline-flex align-items-center gap-2' : 'd-inline-block') . ' text-decoration-none" data-pg-open href="' . h('edit_contact.php?id=' . (int) $id . '&send_to=' . urlencode($list_url)) . '"'
        . ' aria-label="' . h(lang(array('string' => 'Edit {var:1}', 'vars' => (string) $name))) . '">' . $picture . '</a>';
}

/**
 * The duplicates view's order: the contacts of one group together, the
 * groups by their first e-mail address and those without one last. Within a
 * group each address stands together, its copies tied to a user account
 * first, and a contact without an address last. Addresses are compared
 * without case, as merge_contacts() pairs them. Each row gets 'duplicate',
 * what it shares. Pure.
 *
 * @param array $contacts   rows of pg_contact_list_select()
 * @param array $duplicates pg_contact_duplicate_groups(); without it the
 *                          contacts of one address are a group
 * @return array
 */
function pg_contact_list_duplicates_order($contacts, array $duplicates = array())
{
    // Sorts after every address.
    $none = "\u{10FFFF}";
    $keys = array();

    foreach ($contacts as $at => $contact) {
        $address = mb_strtolower((string) $contact['email_address']);
        $address = (trim($address) === '') ? $none : $address;
        $found = $duplicates[(int) $contact['id']] ?? null;
        $first = $found ? $found['first'] : $address;
        $keys[$at] = array(($first === '') ? $none : $first, $found ? (int) $found['group'] : 0, $address, ($contact['user_id'] != '') ? 0 : 1);
        $contacts[$at]['duplicate'] = $found ? $found : array();
    }

    uksort($contacts, function ($one, $other) use ($keys) {
        list($one_first, $one_group, $one_address, $one_account) = $keys[$one];
        list($other_first, $other_group, $other_address, $other_account) = $keys[$other];

        return strcmp($one_first, $other_first)
            ?: ($one_group - $other_group)
            ?: strcmp($one_address, $other_address)
            ?: ($one_account - $other_account)
            ?: ($one - $other);
    });

    return array_values($contacts);
}

/**
 * The rows of a list read: the file pictures and the contact groups of all
 * of them in one query each. The ids are integers, written into the query:
 * the duplicates view reads its rows whole, and a statement takes 65,535
 * placeholders at most.
 *
 * @param array  $user         the viewer (validate_user())
 * @param string $filter
 * @param array  $groups       pg_contact_list_groups()'s answer
 * @param bool   $shows_groups whether the groups column is filled
 * @param array  $contacts     rows of pg_contact_list_select()
 * @return array rows as pg_list_table_page() hands them on
 */
function pg_contact_list_rows($user, $filter, $groups, $shows_groups, $contacts)
{
    $file_ids = array_values(array_unique(array_filter(array_map('intval', array_column($contacts, 'file_id')))));
    $files = array();
    $stamps = array();

    if ($file_ids) {
        $result = db_q('SELECT id, name, timestamp FROM files WHERE id IN (' . implode(',', $file_ids) . ')');

        while ($result && ($row = mysqli_fetch_assoc($result))) {
            $files[(int) $row['id']] = $row['name'];
            $stamps[(int) $row['id']] = (int) $row['timestamp'];
        }
    }

    $memberships = array();
    $contact_ids = array_values(array_unique(array_map('intval', array_column($contacts, 'id'))));

    if ($shows_groups && $contact_ids) {
        $result = db_q('SELECT contact_id, contact_group_id FROM contacts_contact_groups_xref WHERE contact_id IN (' . implode(',', $contact_ids) . ')');

        while ($result && ($row = mysqli_fetch_assoc($result))) {
            $memberships[(int) $row['contact_id']][] = (string) $row['contact_group_id'];
        }
    }

    // The Hot Contacts view's "Followed by": the page's follow-ups and the
    // people holding them, in one query each.
    $followers = ($filter == 'hot_contacts') ? pg_contact_list_followers($contact_ids, pg_contact_list_workspace_on()) : array();
    if ($followers) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
    }

    $people = $followers ? ws_people(array_merge(...array_values($followers))) : array();

    $rows = array();
    $group_options = $shows_groups ? pg_contact_quick_group_options($user) : array();

    foreach ($contacts as $contact) {
        $contact['file_timestamp'] = $stamps[(int) $contact['file_id']] ?? 0;

        if ($followers) {
            $contact['followed_by_cell'] = pg_contact_list_followed_cell($followers[(int) $contact['id']] ?? array(), $people, (int) ($user['id'] ?? 0));
        }

        $group_names = $shows_groups ? pg_contact_quick_group_names($memberships[(int) $contact['id']] ?? array(), $groups) : '';

        $rows[] = pg_contact_list_row($contact, $user, $filter, $group_names, pg_contact_picture_name($contact['file_id'], $files),
            $memberships[(int) $contact['id']] ?? array(), $group_options);
    }

    return $rows;
}

/**
 * An address as one line in the order of its country, the label in front.
 *
 * @param string $label  'Business' or 'Home', translated
 * @param array  $parts  address_1, address_2, city, state, zip_code, country
 * @return string not escaped
 */
function pg_contact_list_address_line($label, $parts)
{
    $line = implode(', ', pg_address_lines($parts, 'contact'));

    return ($line !== '') ? $label . ': ' . $line : '';
}

/**
 * The name a row's editor link reads: the full name, else the company,
 * else the e-mail address.
 *
 * @param array $contact a row of pg_contact_list_select()
 * @return string unescaped
 */
function pg_contact_list_row_name($contact)
{
    return pg_contact_heading_name($contact);
}

/**
 * What a contact is called on its phone card and in its editor link: its
 * name (pg_contact_list_row_name()), else its first phone number, else
 * "No name", so it is never empty.
 *
 * @param array $contact a row of pg_contact_list_select()
 * @return string unescaped
 */
function pg_contact_list_card_name($contact)
{
    foreach (array(pg_contact_list_row_name($contact), $contact['business_phone'] ?? '', $contact['home_phone'] ?? '', $contact['mobile_phone'] ?? '') as $name) {
        $name = trim((string) $name);

        if ($name !== '') {
            return $name;
        }
    }

    return lang('No name');
}

/**
 * One row of the contacts list.
 *
 * @param array  $contact     a row of pg_contact_list_select()
 * @param array  $user        the viewer (validate_user())
 * @param string $filter
 * @param string $group_names the contact's groups, escaped
 * @param string $file_name   the picture's file name when the picture is a file
 * @param array  $member_ids  the ids of every group the contact is in, read
 *                            when the list shows the groups
 * @param array  $group_options the groups field's choices
 *                            (pg_contact_quick_group_options()), empty
 *                            when the groups are not a field
 * @return array array('id', 'class', 'cells' => key => pg_list_cell())
 */
function pg_contact_list_row($contact, $user, $filter, $group_names, $file_name, array $member_ids = array(), array $group_options = array())
{
    $id = (int) $contact['id'];
    $address_view = (pg_contact_list_address_prefix($filter) !== '');
    $duplicates = ($filter == 'all_duplicate_contacts');
    $edit_url = h('edit_contact.php?id=' . $id . '&send_to=' . urlencode(OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_contacts.php?filter=' . $filter));
    $lazy = '<img style="width: 50px;height:50px;" class="img-fluid img-thumbnail lazy" alt="" src="' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/assets/images/loading.gif" data-src="';

    // A picture file deleted in the File Manager leaves file_id behind with
    // no name; that row gets the letters, not PATH alone.
    if (((int) $contact['file_id'] != 0) && ((string) $file_name !== '')) {
        $picture = $lazy . h(pg_file_stamped_address(PATH, $file_name, $contact['file_timestamp'] ?? 0)) . '" />';
    } elseif (((int) $contact['file_id'] == 0) && $contact['image']) {
        $picture = $lazy . h(pg_contact_image_address($contact['image'])) . '" />';
    } else {
        // No picture: the letters of the name, else of the company or the
        // e-mail address (includes/fn/contacts.php).
        $picture = pg_avatar_markup_for($contact['first_name'] ?? '', $contact['last_name'] ?? '', pg_contact_list_row_name($contact), $contact['id'] ?? '', 'pg-avatar-50');
    }

    if ($filter == 'hot_contacts') {
        return pg_contact_list_hot_row($contact, $filter, $picture, $group_names, pg_contact_list_hot_remind($user));
    }

    $cells = array(
        'picture' => pg_list_cell(pg_contact_list_edit_link($id, pg_contact_list_card_name($contact), OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_contacts.php?filter=' . $filter, $picture, true), 'align-middle text-start'),
        'first_name' => pg_list_cell(h($contact['first_name'])),
        'last_name' => pg_list_cell(h($contact['last_name'])),
        'company' => pg_list_cell(h($contact['company'])),
        'actions' => pg_list_cell('<a class="pg-icon-button pg-icon-button-sm" title="' . h(lang('Edit')) . '" aria-label="' . h(lang('Edit')) . '" href="' . $edit_url . '"><i class="bi bi-pencil" aria-hidden="true"></i></a> ' . pg_list_row_ask_menu(), 'align-middle text-nowrap action-buttons'),
    );

    $user_cell = '';

    if (!$address_view) {
        if ($contact['user_id']) {
            $user_cell = (($user['role'] == 0) || ($user['role'] < $contact['user_role']))
                ? '<a class="pg-link-secondary" href="edit_user.php?id=' . (int) $contact['user_id'] . '">' . h($contact['user_username']) . '</a>'
                : h($contact['user_username']);
        }

        foreach (array('business_phone', 'home_phone', 'mobile_phone') as $column) {
            $cells[$column] = pg_contact_list_phone_cell($contact[$column]);
        }

        $cells['email'] = pg_list_cell(($contact['email_address'] != '') ? '<a class="pg-link-secondary" href="mailto:' . h($contact['email_address']) . '">' . h($contact['email_address']) . '</a>' : '');
        $cells['user'] = pg_list_cell($user_cell);
    }

    if ($duplicates) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/contact_duplicates.php');
        $lines = array();

        foreach (array(lang('Business') => 'business_', lang('Home') => 'home_') as $label => $kind) {
            $parts = array();

            foreach (array('address_1', 'address_2', 'city', 'state', 'zip_code', 'country') as $part) {
                $parts[$part] = $contact[$kind . $part] ?? '';
            }

            $line = pg_contact_list_address_line($label, $parts);

            if ($line !== '') {
                $lines[] = h($line);
            }
        }

        $cells['address'] = pg_list_cell(implode('<br />', $lines));
        $shared = $contact['duplicate'] ?? array();
        // The browser sorts the printed rows by this, and rows with the same
        // value keep their order: the groups by their first address, those
        // without one last.
        $first = $shared['first'] ?? '';
        $cells['same'] = pg_list_cell(pg_contact_duplicate_reason_cell($shared), 'align-middle', array(
            'data-pg-sort-value' => h((($first === '') ? '2' : '1 ' . $first) . ' ' . (int) ($shared['group'] ?? 0))));
    } elseif ($address_view) {
        $cells['address'] = pg_list_cell(h($contact['address_1']));

        foreach (array('address_2', 'city', 'state', 'zip_code', 'country') as $column) {
            $cells[$column] = pg_list_cell(h($contact[$column]));
        }
    } else {
        $cells['opt_in'] = pg_list_cell($contact['opt_in'] ? '<span class="material-icons" aria-hidden="true">task_alt</span><span class="visually-hidden">' . h(lang('Yes')) . '</span>' : '', 'align-middle text-center');

        if (array_key_exists('lead_interest', $contact)) {
            $settings = pg_lead_settings();
            $cells['score'] = pg_list_cell(pg_lead_score_list_cell($contact['lead_interest'], $settings['threshold']), 'align-middle text-end');
        }
    }

    $cells['groups'] = pg_list_cell($group_names);
    $cells['last_modified'] = pg_list_cell(pg_list_when($contact['timestamp'], $contact['last_modified_username'] ?? ''));

    // A cell that changes in place carries its field; the rest stay text.
    // The groups are a field only where the list read them.
    $quick_edit = pg_contact_quick_edit_columns($filter, $group_options);

    foreach (array_keys($quick_edit) as $field) {
        if (isset($cells[$field])) {
            $value = ($field === 'groups') ? pg_contact_quick_group_value($member_ids, $group_options) : pg_contact_quick_edit_value($field, $contact, $filter);
            $cells[$field] = pg_list_cell($cells[$field]['html'], $cells[$field]['class'],
                pg_list_edit_cell_attributes($quick_edit, $field, $id, $value));
        }
    }

    // The row drags into the Assistant column's field as the contact's tag.
    return array('id' => (string) $id, 'class' => '', 'cells' => pg_list_cells_export($cells, pg_contact_list_export_figures($contact)),
        'ref' => pg_list_table_ref('contact', $id, pg_contact_list_card_name($contact), 'bi-person-vcard'));
}

/**
 * What "Export this view to Excel" writes for a contact's figures, from the
 * record: the interest score (empty when not scored), the last change and
 * the last visit. Pure.
 *
 * @param array $contact a record of pg_contact_list_select()
 * @return array key => array(type, value), for pg_list_cells_export()
 */
function pg_contact_list_export_figures($contact)
{
    $interest = $contact['lead_interest'] ?? null;

    return array(
        'score' => array('number', (($interest === null) || ($interest === '')) ? null : (int) $interest),
        'last_modified' => array('datetime', pg_list_export_time($contact['timestamp'] ?? null)),
        'last_visit' => array('datetime', pg_list_export_time($contact['lead_last_visit'] ?? null)),
    );
}

/**
 * What each sort code of the contact groups list (view_contact_groups.php)
 * orders by. The type and the description are shown only for a group with
 * an e-mail subscription, so they sort on the shown value: a group without
 * one sorts as blank. Sorted on the stored text, groups whose cells looked
 * empty came first in a descending description sort and were mixed among
 * the Open ones in a type sort (#5262). Pure.
 *
 * @return array  sort code => SQL expression
 */
function pg_contact_group_list_order_map()
{
    return array(
        'name'          => 'contact_groups.name',
        'subscription'  => 'contact_groups.email_subscription',
        'type'          => "IF(contact_groups.email_subscription = 1, contact_groups.email_subscription_type, '')",
        'description'   => "IF(contact_groups.email_subscription = 1, contact_groups.description, '')",
        'created'       => 'contact_groups.created_timestamp',
        'last_modified' => 'contact_groups.last_modified_timestamp',
    );
}
