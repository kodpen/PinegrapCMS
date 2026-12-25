<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - whether every reader of a channel could open the record a
 * change is on (ws_change_readers_open()), which every text a channel reads
 * of a change asks before it names the record and gives its values
 * (change_names.php), and the folder a record that lies in one is or will be
 * kept in, which its card asks (ws_change_sees()).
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
 * and the ERP are open whole to their right.
 *
 * @param array[] $people ws_change_channel_people()
 * @param string  $type
 * @param int[]   $ids    the records; none for one that is not known
 * @return bool
 */
function ws_change_people_open($people, $type, $ids)
{
    $right = (string) (ws_change_types()[(string) $type]['right'] ?? '');
    $narrow = array();

    foreach ($people as $person) {
        if (($right !== '') && empty($person[$right])) {
            return false;
        }

        if (((int) $person['role'] >= 3) && !in_array($right, array('ecommerce', 'erp'), true)) {
            $narrow[] = $person;
        }
    }

    if (empty($people) || empty($narrow)) {
        return !empty($people);
    }

    // Asked record by record, so not of a change of many.
    if (count($ids) !== 1) {
        return false;
    }

    if (ws_change_in_folder($type)) {
        $folders = ws_change_folders_of($type, (int) $ids[0], array());

        return !empty($folders) && ws_change_folders_edited(array_column($narrow, 'id'), $folders);
    }

    foreach ($narrow as $person) {
        if (!ws_change_allowed($person, $type, (int) $ids[0])) {
            return false;
        }
    }

    return true;
}

/**
 * Whether every one of these people below the managers may edit every one of
 * these folders: they were given it, or a folder above it, to edit
 * (pg_folder_edit_access()). One query, however many people.
 *
 * @param int[] $user_ids
 * @param int[] $folder_ids
 * @return bool
 */
function ws_change_folders_edited($user_ids, $folder_ids)
{
    $user_ids = array_values(array_unique(array_map('intval', (array) $user_ids)));
    $rows = pg_folder_access_tree()['rows'];
    $chains = array();

    foreach ((array) $folder_ids as $folder_id) {
        $chain = array();

        for ($at = (int) $folder_id; isset($rows[$at]) && !isset($chain[$at]); $at = (int) $rows[$at]['folder_parent']) {
            $chain[$at] = $at;
        }

        if (!$chain) {
            return false;
        }

        $chains[] = $chain;
    }

    if (!$chains || !$user_ids) {
        return false;
    }

    $given = array();

    foreach ((array) db_items("SELECT aclfolder_user, aclfolder_folder FROM aclfolder
        WHERE aclfolder_rights = 2 AND aclfolder_user IN (" . implode(',', $user_ids) . ") AND aclfolder_folder IN (" . implode(',', array_unique(array_merge(...$chains))) . ")") as $row) {
        $given[(int) $row['aclfolder_user']][(int) $row['aclfolder_folder']] = true;
    }

    foreach ($user_ids as $user_id) {
        foreach ($chains as $chain) {
            if (!array_intersect_key($chain, $given[$user_id] ?? array())) {
                return false;
            }
        }
    }

    return true;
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
 * The kinds whose record is, or will be, kept in a folder: a page or a file
 * in its own, a submitted form in that of its form's page, a folder in the
 * one above it.
 *
 * @param string $type
 * @return bool
 */
function ws_change_in_folder($type)
{
    return in_array((string) $type, array('form', 'record_new', 'page_new', 'form_new', 'file', 'folder'), true);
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

    switch ((string) $type) {
        case 'form':
        case 'record_new':
            $folders = array(($id > 0)
                ? db_value("SELECT p.page_folder FROM forms f INNER JOIN page p ON p.page_id = f.page_id WHERE f.id = '" . $id . "'")
                : db_value("SELECT page_folder FROM page WHERE page_id = '" . $number(((string) $type === 'form') ? 'form_id' : 'form') . "'"));
            break;

        case 'page_new':
        case 'form_new':
            $folders = ($id > 0)
                ? array(db_value("SELECT page_folder FROM page WHERE page_id = '" . $id . "'"))
                : array(pg_page_draft_folder_id(false), $number('folder'));
            break;

        case 'file':
            $folders = array(($id > 0) ? db_value("SELECT folder FROM files WHERE id = '" . $id . "'") : $number('folder_id'));
            break;

        case 'folder':
            $folders = array(($id > 0) ? $id : $number('parent_id'));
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

        return !ws_change_channel_outsider($channel);
    }

    if (ws_change_channel_outsider($channel)) {
        return false;
    }

    return ($told === 'team') || ws_change_people_open(ws_change_channel_people($channel), $type, $ids);
}
