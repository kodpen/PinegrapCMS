<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - whether every reader of a channel could open the record a
 * change is on (ws_change_readers_open()), which every text a channel reads
 * of a change asks before it names the record and gives its values
 * (change_names.php), and whether one reader could, which its card asks by
 * the same functions (ws_change_sees()); and what of a record every visitor
 * reads on the site, told where the answer is no (ws_change_site_facts()).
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
 * The channel whose readers read what is posted in a channel: a discussion's
 * decision is copied into the channel it is about (ws_thread_copy_sync()).
 *
 * @param array|null $channel
 * @return array|null null for no channel
 */
function ws_change_told_channel($channel)
{
    if (!is_array($channel) || ((int) ($channel['id'] ?? 0) <= 0)) {
        return null;
    }

    return ws_channel_is_thread($channel) ? ws_thread_parent_channel($channel) : $channel;
}

/**
 * Whether somebody outside the team reads the channel: a guest's room, or a
 * channel shared with a guest whose share has not ended. A question the
 * database does not answer counts as yes.
 *
 * @param array $channel ws_change_told_channel()
 * @return bool
 */
function ws_change_channel_outsider($channel)
{
    if (ws_channel_is_guest($channel)) {
        return true;
    }

    return ws_guests_ready()
        && ((string) db_value("SELECT COUNT(*) FROM ws_guests WHERE channel_id = '" . (int) $channel['id'] . "' AND ended_at = 0") !== '0');
}

/**
 * The team members who read the channel, with their rights, in one query:
 * the whole team for an open channel, its members for any other.
 *
 * @param array $channel ws_change_told_channel()
 * @return array[] viewers, as ws_viewer_rights() gives them
 */
function ws_change_channel_people($channel)
{
    $erp = pg_user_has_erp_columns() ? 'u.manage_erp, u.manage_erp_cash' : '0 AS manage_erp, 0 AS manage_erp_cash';
    $readonly = pg_user_has_erp_readonly_column() ? 'u.manage_erp_readonly' : '0 AS manage_erp_readonly';
    $members = ((string) ($channel['kind'] ?? '') === 'public') ? ''
        : " INNER JOIN ws_channel_members m ON m.user_id = u.user_id AND m.channel_id = '" . (int) $channel['id'] . "'";
    $people = array();

    foreach ((array) db_items("SELECT u.user_id AS id, u.user_role AS role, u.user_manage_ecommerce AS manage_ecommerce, u.user_manage_forms AS manage_forms,
            u.user_manage_contacts AS manage_contacts, u.user_manage_calendars AS manage_calendars, u.user_manage_emails AS manage_emails, " . $erp . ", " . $readonly . "
        FROM user u" . $members . "
        LEFT JOIN ws_profiles p ON p.user_id = u.user_id
        WHERE " . ws_team_condition()) as $row) {
        $people[] = ws_viewer_rights(array('id' => (int) $row['id'], 'role' => (int) $row['role'], 'member' => true), $row);
    }

    return $people;
}

/**
 * Whether each of these people may open the records: the kind's right, and,
 * for the user role, what narrows that right to some of its records. The shop
 * and the ERP are open whole to their right. A file only who opens it
 * (file_readers.php), at every role. Asked of the readers of a channel for a
 * decision, and of one reader for a card.
 *
 * @param array[] $people ws_change_channel_people(), or one viewer
 * @param string  $type
 * @param int[]   $ids    the records; none for one that is not known
 * @return bool
 */
function ws_change_people_open($people, $type, $ids)
{
    $right = (string) (ws_change_types()[(string) $type]['right'] ?? '');
    $narrow = array();

    if ((string) $type === 'file') {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/file_readers.php');

        if (!ws_files_open_to_all($people, $ids)) {
            return false;
        }
    }

    foreach ($people as $person) {
        if (($right !== '') && empty($person[$right])) {
            return false;
        }

        if (((int) ($person['role'] ?? 9) >= 3) && !in_array($right, array('ecommerce', 'erp'), true)) {
            $narrow[] = $person;
        }
    }

    if (empty($people) || empty($narrow)) {
        return !empty($people);
    }

    $ids = array_values(array_unique(array_map('intval', $ids)));
    $opened = $ids ? ws_change_opened(array_column($narrow, 'id'), $type, $ids) : array();

    if ($opened !== null) {
        foreach ($opened as $theirs) {
            if (array_diff($ids, $theirs)) {
                return false;
            }
        }

        return !empty($opened);
    }

    // Asked record by record, so not of a change of many.
    if (count($ids) !== 1) {
        return false;
    }

    foreach ($narrow as $person) {
        if (!ws_change_allowed($person, $type, $ids[0])) {
            return false;
        }
    }

    return true;
}

/**
 * Which of these records each of these people of the user role opens, in the
 * same few queries however many there are: what they were given
 * (ws_change_given_sql()), what lies in a folder where they may edit it, a
 * review date where the item is theirs as well (view_content_review.php).
 * The event locations are the managers' (view_calendar_event_locations.php).
 *
 * @param int[]  $user_ids people below the managers
 * @param string $type
 * @param int[]  $ids      at least one
 * @return array|null user id => ids; null for a kind asked record by record
 */
function ws_change_opened($user_ids, $type, $ids)
{
    $user_ids = array_values(array_unique(array_map('intval', $user_ids)));
    $ids = array_values(array_unique(array_map('intval', $ids)));
    $opened = array_fill_keys($user_ids, array());

    if ((string) $type === 'event_location') {
        return $opened;
    }

    $given = ws_change_given_sql($type, implode(',', $user_ids), implode(',', $ids));

    if ($given !== '') {
        foreach ((array) db_items($given) as $row) {
            $opened[(int) $row['user_id']][] = (int) $row['record_id'];
        }

        return $opened;
    }

    $folders = ws_change_records_folders($type, $ids);

    if ($folders === null) {
        return null;
    }

    $given = $folders ? ws_change_folders_given($user_ids, $folders) : array();
    $review = ws_assist_rd_kind_of($type);
    $people = array();

    foreach (($review !== '') ? (array) db_items("SELECT item_id, user_id FROM content_review WHERE item_kind = '" . e($review) . "' AND item_id IN (" . implode(',', $ids) . ")") : array() as $row) {
        $people[(int) $row['item_id']] = (int) $row['user_id'];
    }

    foreach ($user_ids as $user_id) {
        foreach ($folders as $id => $folder_id) {
            if (isset($given[$user_id][$folder_id]) && (($review === '') || (($people[$id] ?? 0) === $user_id))) {
                $opened[$user_id][] = $id;
            }
        }
    }

    return $opened;
}

/**
 * The rows of a channel's changes with 'reached' on each whose record is
 * asked: whether the reader opens it. A kind is asked once however many of
 * its cards stand in the channel; ws_change_place_reached() reads the answer
 * and asks for itself where there is none.
 *
 * @param array   $viewer
 * @param array[] $rows   ws_ai_changes
 * @return array[] the same rows in the same order
 */
function ws_change_rows_reached($viewer, $rows)
{
    $asked = array();

    foreach ($rows as $key => $row) {
        if (((int) $row['record_id'] > 0) && ((string) ($row['action'] ?? '') !== 'bulk') && in_array((string) $row['record_type'], ws_change_asked_together(), true)) {
            $asked[(string) $row['record_type']][$key] = (int) $row['record_id'];
        }
    }

    foreach ($asked as $type => $ids) {
        $right = (string) (ws_change_types()[$type]['right'] ?? '');

        // Without the kind's right the record is not asked at all.
        if (($right !== '') && empty($viewer[$right])) {
            continue;
        }

        $opened = ws_change_opened(array((int) $viewer['id']), $type, $ids);

        if ($opened === null) {
            continue;
        }

        foreach ($ids as $key => $id) {
            $rows[$key]['reached'] = in_array($id, $opened[(int) $viewer['id']] ?? array(), true);
        }
    }

    return $rows;
}

/**
 * The calendars of an event's change its reader is told of: all of them for
 * the managers and for who asked for a new event, else the ones given to the reader. What is
 * left out is not said to be there.
 *
 * @param array $viewer
 * @param mixed $ids   calendar ids
 * @param bool  $asker ws_change_asker_reads()
 * @return int[]
 */
function ws_change_calendars_of($viewer, $ids, $asker)
{
    $ids = array_values(array_unique(array_filter(array_map('intval', array_filter((array) $ids, 'is_scalar')))));

    if ($asker || ((int) $viewer['role'] < 3) || empty($ids)) {
        return $ids;
    }

    $given = ws_change_opened(array((int) $viewer['id']), 'calendar', $ids)[(int) $viewer['id']] ?? array();

    return array_values(array_intersect($ids, $given));
}

/**
 * The records of a kind that belong to people of the user role, as SQL giving
 * user_id and record_id. A calendar and an event are theirs by the calendars
 * given to them (validate_calendar_access()), a contact group, its members and
 * a contact by the contact groups (validate_contact_group_access(),
 * pg_contact_owner_sql()), a campaign by having made it (email_campaigns.php).
 *
 * @param string $type
 * @param string $user_ids whole numbers, comma separated
 * @param string $ids      whole numbers, comma separated
 * @return string '' for a kind nobody is given
 */
function ws_change_given_sql($type, $user_ids, $ids)
{
    switch ((string) $type) {
        case 'calendar_event':
            return "SELECT DISTINCT u.user_id, x.calendar_event_id AS record_id FROM calendar_events_calendars_xref x
                INNER JOIN users_calendars_xref u ON u.calendar_id = x.calendar_id
                WHERE x.calendar_event_id IN (" . $ids . ") AND u.user_id IN (" . $user_ids . ")";

        case 'calendar':
            return "SELECT DISTINCT user_id, calendar_id AS record_id FROM users_calendars_xref
                WHERE calendar_id IN (" . $ids . ") AND user_id IN (" . $user_ids . ")";

        case 'contact':
            return "SELECT DISTINCT u.user_id, x.contact_id AS record_id FROM contacts_contact_groups_xref x
                INNER JOIN users_contact_groups_xref u ON u.contact_group_id = x.contact_group_id
                WHERE x.contact_id IN (" . $ids . ") AND u.user_id IN (" . $user_ids . ")";

        case 'contact_group':
        case 'group_members':
            return "SELECT DISTINCT user_id, contact_group_id AS record_id FROM users_contact_groups_xref
                WHERE contact_group_id IN (" . $ids . ") AND user_id IN (" . $user_ids . ")";

        case 'campaign':
            return "SELECT created_user_id AS user_id, id AS record_id FROM email_campaigns
                WHERE id IN (" . $ids . ") AND created_user_id IN (" . $user_ids . ")";
    }

    return '';
}

/**
 * Which of a job's records (ws_assist_items) a reader does not open, of the
 * kinds whose card asks the record: its row on the job's card is then
 * without the name and the words.
 *
 * @param array  $viewer
 * @param string $type
 * @param int[]  $ids
 * @return int[]
 */
function ws_change_closed($viewer, $type, $ids)
{
    if (!in_array((string) $type, array_merge(array('page', 'file', 'comment', 'folder', 'redirect'), ws_change_right_narrowed()), true)
        || !$ids || ws_change_people_open(array($viewer), $type, $ids)) {
        return array();
    }

    return array_values(array_diff(array_map('intval', $ids), (array) ws_change_opened_by($viewer, $type, $ids)));
}

/**
 * Which of these records one reader opens: ws_change_opened() for the user
 * role; a file also from the managers up, who edit every folder and do not
 * open every file (file_readers.php).
 *
 * @param array  $viewer
 * @param string $type
 * @param int[]  $ids    at least one
 * @return int[]|null null for a kind asked record by record
 */
function ws_change_opened_by($viewer, $type, $ids)
{
    if ((string) $type === 'file') {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/file_readers.php');
        $ids = ws_file_ids_opened($viewer, $ids);

        if (!$ids || ((int) ($viewer['role'] ?? 9) < 3)) {
            return $ids;
        }
    }

    $opened = ws_change_opened(array((int) $viewer['id']), $type, $ids);

    return ($opened === null) ? null : array_map('intval', $opened[(int) $viewer['id']] ?? array());
}

/**
 * Which of these folders each of these people below the managers may edit:
 * they were given it, or a folder above it, to edit (pg_folder_edit_access()).
 * One query, however many people and folders.
 *
 * @param int[] $user_ids
 * @param int[] $folder_ids
 * @return array user id => (folder id => true)
 */
function ws_change_folders_given($user_ids, $folder_ids)
{
    $user_ids = array_values(array_unique(array_map('intval', (array) $user_ids)));
    $rows = pg_folder_access_tree()['rows'];
    $chains = array();

    foreach (array_unique(array_map('intval', (array) $folder_ids)) as $folder_id) {
        for ($at = $folder_id; isset($rows[$at]) && !isset($chains[$folder_id][$at]); $at = (int) $rows[$at]['folder_parent']) {
            $chains[$folder_id][$at] = $at;
        }
    }

    if (!$chains || !$user_ids) {
        return array();
    }

    $given = array();
    $out = array();

    foreach ((array) db_items("SELECT aclfolder_user, aclfolder_folder FROM aclfolder
        WHERE aclfolder_rights = 2 AND aclfolder_user IN (" . implode(',', $user_ids) . ") AND aclfolder_folder IN (" . implode(',', array_unique(array_merge(...array_values($chains)))) . ")") as $row) {
        $given[(int) $row['aclfolder_user']][(int) $row['aclfolder_folder']] = true;
    }

    foreach ($given as $user_id => $theirs) {
        foreach ($chains as $folder_id => $chain) {
            if (array_intersect_key($chain, $theirs)) {
                $out[$user_id][$folder_id] = true;
            }
        }
    }

    return $out;
}

/**
 * The folders among these that every visitor opens: open to all by their own
 * access type or the one above them, neither in the Recycle Bin nor archived.
 *
 * @param int[] $folder_ids
 * @return bool whether each of them is
 */
function ws_change_folders_public($folder_ids)
{
    $folder_ids = array_values(array_unique(array_map('intval', (array) $folder_ids)));
    $tree = pg_folder_access_tree();

    foreach ($folder_ids as $folder_id) {
        if (!isset($tree['rows'][$folder_id]) || (pg_folder_access_resolve($tree['rows'], $folder_id, $tree['bin']) !== 'public')) {
            return false;
        }
    }

    return $folder_ids
        && ((int) db_value("SELECT COUNT(*) FROM folder WHERE folder_id IN (" . implode(',', $folder_ids) . ") AND folder_archived <> '1'") === count($folder_ids));
}

/**
 * Whether anybody can open the records on the site: a page in a folder open
 * to all, a file every visitor opens, an approved comment on such a page and
 * on a record that is shown. Asked of the record before and after the change:
 * what was not on the site is not told because it is now, nor the other way
 * round. A page being published or a comment approved is asked after the
 * change alone, a deleted record before it.
 *
 * @param string     $type
 * @param array|null $record the record before the change; null for a new one
 * @param int[]      $ids
 * @param string     $action
 * @return bool
 */
function ws_change_on_site($type, $record, $ids, $action)
{
    $deleted = ((string) $action === 'delete');
    $in = implode(',', array_map('intval', $ids));

    if (!$ids) {
        return false;
    }

    if ((string) $type === 'comment') {
        // Deleted, its row is gone: what it held is still at hand.
        if ($deleted) {
            $rows = array((array) $record);
            $rows[0]['page_folder'] = db_value("SELECT page_folder FROM page WHERE page_id = '" . (int) ($record['page_id'] ?? 0) . "'");
        } else {
            $rows = (array) db_items("SELECT c.published, c.item_type, c.item_id, p.page_folder FROM comments c INNER JOIN page p ON p.page_id = c.page_id WHERE c.id IN (" . $in . ")");
        }

        if (!$rows || (count($rows) !== count($ids))) {
            return false;
        }

        foreach ($rows as $row) {
            if (((int) ($row['published'] ?? 0) !== 1) || !ws_change_comment_item_shown((string) ($row['item_type'] ?? ''), (int) ($row['item_id'] ?? 0))) {
                return false;
            }
        }

        return ws_change_folders_public(array_column($rows, 'page_folder'));
    }

    if ((string) $type === 'file') {
        if (is_array($record) && (((int) ($record['attachment'] ?? 1) !== 0) || !ws_change_folders_public(array((int) ($record['folder'] ?? 0))))) {
            return false;
        }

        // A deleted file lies in the bin; who else it was kept from stays.
        $where = $deleted ? 'files.id > 0' . pg_files_not_chat_sql('files.id') : pg_files_public_sql();

        return (int) db_value("SELECT COUNT(*) FROM files WHERE files.id IN (" . $in . ") AND " . $where) === count($ids);
    }

    if (is_array($record) && ((string) $type !== 'page_publish') && !ws_change_folders_public(array((int) ($record['page_folder'] ?? 0)))) {
        return false;
    }

    if ($deleted) {
        return is_array($record);
    }

    $folders = (array) db_items("SELECT page_id, page_folder FROM page WHERE page_id IN (" . $in . ")");

    return (count($folders) === count($ids)) && ws_change_folders_public(array_column($folders, 'page_folder'));
}

/**
 * Whether what a comment was written on is shown to every visitor. Who sees
 * the record of a form is the page's filters' to say, so one on a record is
 * not counted as shown.
 *
 * @param string $item_type comments.item_type
 * @param int    $item_id
 * @return bool
 */
function ws_change_comment_item_shown($item_type, $item_id)
{
    $shown = array(
        'product'        => array('products', 'enabled'),
        'product_group'  => array('product_groups', 'enabled'),
        'calendar_event' => array('calendar_events', 'published'),
    );

    if ($item_type === '') {
        return true;
    }

    return isset($shown[$item_type])
        && ((int) db_value("SELECT " . $shown[$item_type][1] . " FROM " . $shown[$item_type][0] . " WHERE id = '" . (int) $item_id . "'") === 1);
}

/**
 * The folder each of these records lies in: a page's, a file's (a design's
 * file is not the user role's), that of the page of a form or a comment, a
 * folder itself. A draft page counts in the folder it will be published to.
 *
 * @param string $type
 * @param int[]  $ids  at least one
 * @return array|null id => folder id, without a record that is gone; null for
 *                    a kind that lies in no folder
 */
function ws_change_records_folders($type, $ids)
{
    $in = implode(',', array_map('intval', $ids));

    switch ((string) $type) {
        case 'form':
        case 'record_new':
        case 'record_translation':
        case 'record_review_date':
            $sql = "SELECT f.id AS id, p.page_id, p.page_folder AS folder FROM forms f INNER JOIN page p ON p.page_id = f.page_id WHERE f.id IN (" . $in . ")";
            break;

        case 'comment':
            $sql = "SELECT c.id AS id, p.page_id, p.page_folder AS folder FROM comments c INNER JOIN page p ON p.page_id = c.page_id WHERE c.id IN (" . $in . ")";
            break;

        case 'page':
        case 'page_new':
        case 'form_new':
        case 'review_date':
            $sql = "SELECT page_id AS id, page_id, page_folder AS folder FROM page WHERE page_id IN (" . $in . ")";
            break;

        case 'file':
            $sql = "SELECT id, folder FROM files WHERE id IN (" . $in . ") AND design <> '1'";
            break;

        case 'folder':
            return array_combine($ids, $ids);

        default:
            return null;
    }

    $rows = (array) db_items($sql);
    $judged = ($rows && isset($rows[0]['page_id'])) ? pg_page_draft_judged_folders() : array();
    $folders = array();

    foreach ($rows as $row) {
        $folders[(int) $row['id']] = (int) ($judged[(int) ($row['page_id'] ?? 0)] ?? $row['folder']);
    }

    return $folders;
}

/**
 * The folders the record of ws_change_in_folder() lies in, or will once the
 * change is made: a new page waits among the drafts and goes to the folder it
 * names.
 *
 * @param string $type
 * @param int    $id     0 for a record not made yet
 * @param array  $values field => new value
 * @return int[] none where it is not known
 */
function ws_change_folders_of($type, $id, $values)
{
    $id = (int) $id;
    $number = function ($name) use ($values) {
        $value = $values[$name] ?? 0;

        return is_scalar($value) ? (int) $value : 0;
    };

    if ($id > 0) {
        return array_values(array_filter((array) ws_change_records_folders($type, array($id))));
    }

    switch ((string) $type) {
        case 'form':
        case 'record_new':
            $page_id = $number(((string) $type === 'form') ? 'form_id' : 'form');
            $folders = array(pg_page_judged_folder($page_id, (int) db_value("SELECT page_folder FROM page WHERE page_id = '" . $page_id . "'")));
            break;

        case 'page_new':
        case 'form_new':
            $folders = array(pg_page_draft_folder_id(false), $number('folder'));
            break;

        case 'file':
            $folders = array($number('folder_id'));
            break;

        case 'folder':
            $folders = array($number('parent_id'));
            break;

        default:
            $folders = array();
    }

    return array_values(array_unique(array_filter(array_map('intval', $folders))));
}

/**
 * Whether a reader may edit the folder a card's record lies in or will lie
 * in. The managers edit every folder.
 *
 * @param array  $viewer
 * @param string $type
 * @param array  $row    ws_ai_changes
 * @return bool
 */
function ws_change_folder_reached($viewer, $type, $row)
{
    if ((int) ($viewer['role'] ?? 9) < 3) {
        return true;
    }

    $values = array_column((array) json_decode((string) ($row['fields'] ?? ''), true), 'to', 'name');
    $folders = ws_change_folders_of($type, (int) $row['record_id'], $values);

    foreach ($folders as $folder_id) {
        if (!pg_folder_edit_access($folder_id, (int) $viewer['id'], (int) $viewer['role'])) {
            return false;
        }
    }

    return !empty($folders);
}

/**
 * The channels the tasks a change is on stand in.
 *
 * @param int[] $task_ids
 * @return int[] 0 among them for a task without a channel or one not found
 */
function ws_change_task_channels($task_ids)
{
    $task_ids = array_values(array_unique(array_filter(array_map('intval', (array) $task_ids))));

    if (!$task_ids) {
        return array(0);
    }

    $rows = (array) db_items("SELECT id, channel_id FROM ws_tasks WHERE id IN (" . implode(',', $task_ids) . ")");
    $channels = array_map('intval', array_column($rows, 'channel_id'));

    if (count($rows) !== count($task_ids)) {
        $channels[] = 0;
    }

    return array_values(array_unique($channels));
}

/**
 * The channels the record of a kind told in its own place is kept in.
 *
 * @param string     $type
 * @param array|null $record the record; for a new one the change's values
 * @param array      $change ws_change_readers_open()
 * @return int[] 0 among them for none
 */
function ws_change_places($type, $record, $change = array())
{
    $type = (string) $type;
    $given = (array) ($change['values'] ?? array()) + (array) $record;
    $first = function ($value) {
        $value = is_array($value) ? reset($value) : $value;

        return is_scalar($value) ? (int) $value : 0;
    };
    $id = (int) ($change['id'] ?? ($record['id'] ?? 0));
    $ids = $change['ids'] ?? array($id);

    // On a task named by its fields, or by the row of a note or an entry.
    if (in_array($type, array('task_note', 'task_note_edit', 'task_file', 'task_time', 'approval'), true)) {
        return ws_change_task_channels(array($first($record['task_id'] ?? ($given['task_id'] ?? 0))));
    }

    // The task copied, and the copy.
    if ($type === 'task_copy') {
        return ws_change_task_channels(array($first($given['task_id'] ?? 0), $id));
    }

    if (in_array($type, array('task', 'task_item', 'task_repeat', 'task_restore', 'task_handover', 'task_timer'), true)) {
        return ws_change_task_channels($ids);
    }

    // The record is the channel itself.
    if (in_array($type, array('channel', 'board_statuses', 'board_import'), true)) {
        return $ids ? array_map('intval', $ids) : array(0);
    }

    $place = $first($record['channel_id'] ?? ($given['channel_id'] ?? 0));

    if (($place <= 0) && ($type === 'mail_reply') && ($first($given['conversation_id'] ?? 0) > 0)) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_kind_files.php');
        $place = (int) (ws_ai_mk_channel($first($given['conversation_id']))['id'] ?? 0);
    }

    return array($place);
}

/**
 * Whether every reader of the channel could open the record a change is on,
 * by the list its kind stands in (ws_change_decision_kinds()). The readers
 * and the record's place are each read once, however many records the change
 * is on.
 *
 * @param string     $type
 * @param array|null $record  the record; for a new one the change's values
 * @param array|null $channel where the text is posted
 * @param array      $change  action, id (a new record's), values (field => new
 *                            value), ids (the records of a change of many)
 * @return bool
 */
function ws_change_readers_open($type, $record, $channel, $change = array())
{
    $told = ws_change_decision_told($type);
    $channel = ws_change_told_channel($channel);

    if (($channel === null) || in_array($told, array('', 'own'), true)) {
        return false;
    }

    if ($told === 'named') {
        return true;
    }

    $action = (string) ($change['action'] ?? 'update');
    $ids = $change['ids'] ?? array((int) ($change['id'] ?? ($record['id'] ?? 0)));
    $ids = array_values(array_unique(array_filter(array_map('intval', (array) $ids))));

    if ($told === 'site') {
        return ws_change_on_site($type, (($action === 'create') || isset($change['ids'])) ? null : $record, $ids, $action);
    }

    // A guest opens the conversation of a channel and what is on the site, not
    // the channel's notes, memory, files or board.
    if (ws_change_channel_outsider($channel)) {
        return false;
    }

    if (in_array($told, array('place', 'shared'), true)) {
        $elsewhere = array_diff(ws_change_places($type, $record, $change), array((int) $channel['id']));

        if (!$elsewhere) {
            return true;
        }

        if (($told === 'place') || in_array(0, $elsewhere, true)) {
            return false;
        }

        $places = ws_channels_by_ids($elsewhere);

        foreach ($elsewhere as $place) {
            if ((string) ($places[$place]['kind'] ?? '') !== 'public') {
                return false;
            }
        }

        return true;
    }

    return ($told === 'team') || ws_change_people_open(ws_change_channel_people($channel), $type, $ids);
}

/**
 * The fields of a kind that a page of the site prints: the one that names the
 * record first. A kind that is not here has no public side. Pure.
 *
 * @return array kind => field names (ws_change_types())
 */
function ws_change_site_fields()
{
    return array(
        'product'        => array('short_description', 'price'),
        'calendar_event' => array('name', 'location', 'start_time', 'end_time'),
    );
}

/**
 * What a visitor reads of these records on the site now, by the rules the
 * site map lists them by (includes/fn/site_records.php). The number of
 * queries does not grow with the records. A look that fails answers as if none
 * were on the site: it never stops the change that asked.
 *
 * @param string $type
 * @param int[]  $ids
 * @return array id => field => value as it is stored, null for one the page
 *               does not print; a record that is not on the site is left out
 */
function ws_change_site_records($type, $ids)
{
    $ids = array_values(array_unique(array_filter(array_map('intval', (array) $ids))));

    if (!$ids || !isset(ws_change_site_fields()[(string) $type])) {
        return array();
    }

    try {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/site_records.php');

        if ((string) $type === 'calendar_event') {
            return pg_site_events_shown($ids);
        }

        return array_map(function ($product) {
            return array('short_description' => $product['name'], 'price' => $product['price']);
        }, pg_site_products_shown($ids));
    } catch (\Throwable $error) {
        return array();
    }
}

/**
 * What the site showed of a record before a change and shows after it: its
 * name, and what of the rest the change made different; all of it for a new or
 * a deleted record. Nothing for one that was not on the site at one of the
 * two: what was not there is not told because it is now, nor the other way
 * round. Pure.
 *
 * @param string     $type
 * @param string     $action
 * @param array|null $before one record of ws_change_site_records()
 * @param array|null $after
 * @return array[] name, and from, to or both
 */
function ws_change_site_facts($type, $action, $before, $after)
{
    $facts = array();
    $needs_before = ((string) $action !== 'create');
    $needs_after = ((string) $action !== 'delete');

    if (($needs_before && !is_array($before)) || ($needs_after && !is_array($after))) {
        return array();
    }

    foreach (ws_change_site_fields()[(string) $type] ?? array() as $place => $name) {
        $sides = array();

        if ($needs_before) {
            $sides['from'] = $before[$name] ?? null;
        }

        if ($needs_after) {
            $sides['to'] = $after[$name] ?? null;
        }

        if (in_array(null, $sides, true) || (implode('', $sides) === '')) {
            continue;
        }

        if ((count($sides) === 2) && ((string) $sides['from'] === (string) $sides['to'])) {
            if ($place > 0) {
                continue;
            }

            unset($sides['from']);
        }

        $facts[] = array('name' => $name) + $sides;
    }

    return $facts;
}

/**
 * The public side of a change as value lines, as a decision writes them.
 *
 * @param array   $kind  the kind (ws_change_types())
 * @param string  $type
 * @param array[] $facts ws_change_site_facts()
 * @return string[]
 */
function ws_change_site_lines($kind, $type, $facts)
{
    $lines = array();

    foreach ($facts as $fact) {
        $shown = array();

        foreach (array_intersect_key($fact, array('from' => 1, 'to' => 1)) as $value) {
            // The day alone of an event whose hour the page does not print.
            $shown[] = '“' . (preg_match('/^\d{4}-\d\d-\d\d$/', (string) $value) && ($fact['name'] !== 'name')
                ? pg_short_time_text((int) strtotime((string) $value), 'date')
                : ws_change_show($type, $fact['name'], $value, 120)) . '”';
        }

        $lines[] = (string) (ws_change_field($kind, $fact['name'])[2] ?? $fact['name']) . ': ' . implode(' → ', $shown);
    }

    return $lines;
}

/**
 * What a decision says to readers who may not open the record: its public
 * side, then the names of the other fields that changed.
 *
 * @param array   $kind
 * @param string  $type
 * @param string  $action
 * @param array[] $fields the change's fields
 * @param array[] $facts  ws_change_site_facts()
 * @return string[]
 */
function ws_change_site_said($kind, $type, $action, $fields, $facts)
{
    $told = array_column($facts, 'name');
    $others = ((string) $action === 'update') ? array_filter((array) $fields, function ($item) use ($told) {
        return !in_array((string) ($item['name'] ?? ''), $told, true);
    }) : array();

    return array_merge(ws_change_site_lines($kind, $type, $facts), ws_change_decision_changed($kind, $type, $others));
}

/**
 * A record's public side before its change, asked just before the write.
 *
 * @param string $type
 * @param string $action
 * @param int    $record_id
 * @return array|null null for a kind without one, a new record and a record
 *                    that is not on the site
 */
function ws_change_site_before($type, $action, $record_id)
{
    return ((string) $action === 'create') ? null : (ws_change_site_records($type, array($record_id))[(int) $record_id] ?? null);
}

/**
 * The public side of a change just written.
 *
 * @param string     $type
 * @param string     $action
 * @param int        $record_id
 * @param array|null $before ws_change_site_before()
 * @return array[] ws_change_site_facts()
 */
function ws_change_site_after($type, $action, $record_id, $before)
{
    if (((string) $action === 'delete') || (((string) $action !== 'create') && ($before === null))) {
        return ws_change_site_facts($type, $action, $before, null);
    }

    return ws_change_site_facts($type, $action, $before, ws_change_site_records($type, array($record_id))[(int) $record_id] ?? null);
}

/**
 * Keeps a change's public side with it, for its card: a reader of the card is
 * then told what the site showed at the time, without asking the site.
 *
 * @param int     $change_id ws_ai_changes
 * @param array[] $facts     ws_change_site_facts()
 */
function ws_change_site_keep($change_id, $facts)
{
    if (!$facts) {
        return;
    }

    // A deleted record is kept there whole.
    $held = (string) db_value("SELECT snapshot FROM ws_ai_changes WHERE id = '" . (int) $change_id . "'");
    $kept = ($held === '') ? array() : json_decode($held, true);

    if (is_array($kept)) {
        db_q("UPDATE ws_ai_changes SET snapshot = ? WHERE id = ?", array(json_encode(array('site' => $facts) + $kept, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), (int) $change_id));
    }
}

/**
 * How many records of a change of many are named by their public side.
 */
function ws_change_site_many()
{
    return 5;
}

/**
 * The public side of the first records of a bulk change before it is made.
 *
 * @param array $spec
 * @param int[] $ids every record it takes
 * @return array id => ws_change_site_records(); empty where one of the
 *               records is not on the site
 */
function ws_change_site_bulk_before($spec, $ids)
{
    if ((string) ($spec['action'] ?? '') === 'create') {
        return array();
    }

    $shown = ws_change_site_records((string) ($spec['type'] ?? ''), $ids);

    if (!$ids || (count($shown) !== count(array_unique($ids)))) {
        return array();
    }

    ksort($shown);

    return array_slice($shown, 0, ws_change_site_many(), true);
}

/**
 * The public side of a bulk change that is done.
 *
 * @param array $spec
 * @param int[] $ids    every record it took
 * @param array $before ws_change_site_bulk_before()
 * @return array[] the ws_change_site_facts() of the first records; empty
 *                 where one of all the records is not on the site
 */
function ws_change_site_bulk_after($spec, $ids, $before)
{
    if (!$before) {
        return array();
    }

    $action = (string) ($spec['action'] ?? 'update');
    $after = ($action === 'delete') ? array() : ws_change_site_records((string) $spec['type'], $ids);

    if (($action !== 'delete') && (count($after) !== count(array_unique($ids)))) {
        return array();
    }

    $facts = array();

    foreach ($before as $id => $shown) {
        $facts[] = ws_change_site_facts((string) $spec['type'], $action, $shown, $after[$id] ?? null);
    }

    return array_values(array_filter($facts));
}

/**
 * One record of a bulk change by its public side: its name with the rest in
 * brackets.
 *
 * @param array   $kind
 * @param string  $type
 * @param array[] $facts ws_change_site_facts()
 * @return string '' for a record without a name
 */
function ws_change_site_record_said($kind, $type, $facts)
{
    $name = ws_change_site_name($type, $facts);

    if ($name === '') {
        return '';
    }

    $rest = ws_change_site_lines($kind, $type, ws_change_site_beside($type, $facts));

    return '“' . $name . '”' . ($rest ? ' (' . implode(' · ', $rest) . ')' : '');
}

/**
 * The records of a bulk change by their public side, in one line.
 *
 * @param array   $kind
 * @param string  $type
 * @param array[] $records ws_change_site_bulk_after()
 * @param int     $total   how many the change was made on
 * @return string
 */
function ws_change_site_bulk_said($kind, $type, $records, $total)
{
    $said = array_filter(array_map(function ($facts) use ($kind, $type) {
        return ws_change_site_record_said($kind, $type, (array) $facts);
    }, (array) $records), 'strlen');

    return $said ? implode(', ', $said) . (((int) $total > count($said)) ? ' …' : '') : '';
}

/**
 * The name the site shows of a record, after its change. Pure.
 *
 * @param string  $type
 * @param array[] $facts
 * @return string
 */
function ws_change_site_name($type, $facts)
{
    $name = ws_change_site_fields()[(string) $type][0] ?? '';

    foreach ($facts as $fact) {
        if ((string) ($fact['name'] ?? '') === $name) {
            return mb_substr((string) ($fact['to'] ?? ($fact['from'] ?? '')), 0, 120);
        }
    }

    return '';
}

/**
 * The facts said beside the name: the name itself only where it changed. Pure.
 *
 * @param string  $type
 * @param array[] $facts
 * @return array[]
 */
function ws_change_site_beside($type, $facts)
{
    $name = ws_change_site_fields()[(string) $type][0] ?? '';

    return array_values(array_filter($facts, function ($fact) use ($name) {
        return ((string) ($fact['name'] ?? '') !== $name) || (isset($fact['from'], $fact['to']));
    }));
}

/**
 * Heads the cards a reader may not read with the public side of their change,
 * as it was kept when the change was made. One still to be made says its kind
 * alone: what it proposes is not on the site. Pure.
 *
 * @param array[] $rows ws_ai_changes
 * @param array   $out  ws_changes_map(): the cards by message or request
 * @return array the cards
 */
function ws_change_site_cards($rows, $out)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_way_back.php');
    $types = ws_change_types();
    $kept = array();

    foreach ($rows as $row) {
        if (isset(ws_change_site_fields()[(string) $row['record_type']]) && in_array((string) $row['status'], array('applied', 'undone'), true)) {
            $held = json_decode((string) ($row['snapshot'] ?? ''), true);

            if (!empty($held['site']) && is_array($held['site'])) {
                $kept[(int) $row['id']] = array($row, $held['site']);
            }
        }
    }

    foreach ($out as $place => $cards) {
        foreach ($cards as $at => $card) {
            if (empty($card['hidden']) || !isset($kept[(int) ($card['id'] ?? 0)])) {
                continue;
            }

            list($row, $facts) = $kept[(int) $card['id']];
            $type = (string) $row['record_type'];

            if ((string) $row['action'] === 'bulk') {
                $out[$place][$at]['record_label'] = ws_change_site_bulk_said($types[$type], $type, $facts, (int) ($card['count'] ?? 0));
                continue;
            }

            $name = ws_change_site_name($type, $facts);

            if ($name !== '') {
                $out[$place][$at]['record_label'] = implode(' · ', array_merge(
                    array(ws_change_kind_said('“' . $name . '” (' . $types[$type]['label'] . ')', (string) $row['action'], (string) $row['status'], ((string) $row['action'] === 'delete') && (ws_change_bin_of($type) === 'site'))),
                    ws_change_site_lines($types[$type], $type, ws_change_site_beside($type, $facts))
                ));
            }
        }
    }

    return $out;
}
