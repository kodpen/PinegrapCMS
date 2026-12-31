<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - who may see and do what.
 *
 * Every path into the module asks these functions and nothing else: the
 * screens, the AJAX actions, the external API, the device notifications, the
 * record drawers on other screens and the file gate. A rule changed here
 * changes everywhere at once, which is the point - a message hidden from a
 * person's screen must also stay out of their phone and out of an order
 * screen's "where was this discussed" list.
 *
 * The user table is not the staff table: every member of a membership site is
 * a row there with role 3. A basic user is part of the team only while the
 * account holds manage_workspace; staff (roles 0-2) are part of it unless
 * their workspace profile excludes them.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/site_keeper_number.php');

/**
 * Is the schema in place?
 *
 * Files land before the schema does, so every entry point asks first and the
 * module stays silent rather than failing until the upgrade has run. The last
 * tables of the step and the permission columns answer for the rest.
 *
 * @param bool $recheck
 * @return bool
 */
function ws_ready($recheck = false)
{
    static $ready = null;

    if (($ready !== null) && !$recheck) {
        return $ready;
    }

    $ready = false;

    if (!class_exists('db') || !isset(db::$con) || !db::$con) {
        return $ready;
    }

    $tables = array('ws_channels', 'ws_messages', 'ws_tasks', 'ws_inbox', 'ws_event_people');

    $ready = true;

    foreach ($tables as $table) {
        // pg_schema_has() keeps a "no" for the request as well: a recheck
        // after the installer has created the tables must ask again.
        if ($recheck) {
            pg_schema_forget($table);
        }

        $ready = $ready && pg_schema_has($table);
    }

    $ready = $ready && function_exists('pg_user_has_ws_columns') && pg_user_has_ws_columns();

    return $ready;
}

/**
 * Switched on and ready.
 *
 * @return bool
 */
function ws_enabled()
{
    return defined('WORKSPACE_ENABLED') && WORKSPACE_ENABLED && ws_ready();
}

/**
 * The key an account's answer is kept under in a cache of this request: a
 * new one once the account is asked again (ws_person_ask_again()), and one of
 * its own while a step is carried (ws_request_carry()), so the answer of
 * before is not found. Pure but for the two.
 *
 * @param int $user_id
 * @return string
 */
function ws_person_key($user_id)
{
    return (int) $user_id . '.' . (int) ($GLOBALS['ws_person_rounds'][(int) $user_id] ?? 0) . (empty($GLOBALS['ws_request_carried']) ? '' : 'c');
}

/**
 * Lets the answers kept about one account go, so that each function that
 * keeps one (its rights, its channels, the departments it leads) reads it
 * anew when it is asked next. The rights of other people stay. A run that
 * goes on for minutes calls it before each step (request_place.php); a
 * screen never does.
 *
 * An answer kept about a record (a note's lock, a channel held for a screen,
 * the shares of a flow, whether an assistant is on) is read anew as well:
 * ws_person_asks counts the calls for the caches that hold one.
 *
 * @param int $user_id
 */
function ws_person_ask_again($user_id)
{
    $GLOBALS['ws_person_rounds'][(int) $user_id] = (int) ($GLOBALS['ws_person_rounds'][(int) $user_id] ?? 0) + 1;
    $GLOBALS['ws_person_asks'] = (int) ($GLOBALS['ws_person_asks'] ?? 0) + 1;

    $held = &ws_channel_rows_held();
    $held = array();
}

/**
 * Carries a step of an assistant's request or of a flow's run. Meanwhile
 * the session that carries it gives its inspections to nobody
 * (ws_audit_open()).
 *
 * @param callable $step
 * @return mixed what $step returns
 */
function ws_request_carry($step)
{
    $GLOBALS['ws_request_carried'] = (int) ($GLOBALS['ws_request_carried'] ?? 0) + 1;

    try {
        return $step();
    } finally {
        $GLOBALS['ws_request_carried']--;
    }
}

/**
 * Whether a request or a run takes a step now (ws_request_carry()).
 *
 * @return bool
 */
function ws_request_carried()
{
    return (int) ($GLOBALS['ws_request_carried'] ?? 0) > 0;
}

/**
 * The rights of one account in the workspace.
 *
 * $user is the array validate_user() or pg_load_user_row() returns; any right
 * it does not carry is read from the table. The answer is cached per account
 * for the request, or until the account is asked again
 * (ws_person_ask_again()).
 *
 * @param array $user
 * @return array id, role, member, assign, board, settings, replies
 */
function ws_rights($user)
{
    static $cache = array();

    $id = (int) ($user['id'] ?? 0);
    $key = ws_person_key($id);

    if (isset($cache[$key])) {
        return $cache[$key];
    }

    $role = (int) ($user['role'] ?? 3);

    $rights = array(
        'id'       => $id,
        'role'     => $role,
        'member'   => false,
        'assign'   => false,
        'board'    => false,
        'settings' => false,
        'replies'  => false,
    );

    if (($id <= 0) || !ws_ready()) {
        return $cache[$key] = $rights;
    }

    if (!array_key_exists('manage_workspace', $user)) {
        $row = db_item("SELECT manage_workspace, manage_workspace_assign, manage_workspace_board, manage_workspace_settings
            FROM user WHERE user_id = '" . $id . "'");

        if (is_array($row)) {
            $user = array_merge($user, $row);
        }
    }

    // A profile can take a staff account out of the team - an agency designer
    // who only ever touches the page styles has no business in its channels.
    $excluded = ((int) ($user['workspace_excluded'] ?? db_value("SELECT excluded FROM ws_profiles WHERE user_id = '" . $id . "'")) === 1);

    if ($role < 3) {
        $member = ws_rights_is_member($role, 0, $excluded);
        $rights['member'] = $member;
        $rights['assign'] = $member;
        $rights['board'] = $member;
        $rights['settings'] = $member;
        $rights['replies'] = ws_rights_team_replies($role, $member, 0);

        return $cache[$key] = $rights;
    }

    if (ws_rights_is_member($role, $user['manage_workspace'] ?? 0, $excluded)) {
        $rights['member'] = true;
        $rights['assign'] = !empty($user['manage_workspace_assign']);
        $rights['board'] = !empty($user['manage_workspace_board']);
        $rights['settings'] = !empty($user['manage_workspace_settings']);

        // Read on its own behind its own probe: the login query and the
        // SELECT above never name it, so a site between its new files and
        // the upgrade keeps working.
        if (!array_key_exists('manage_workspace_replies', $user) && ws_team_replies_column()) {
            $user['manage_workspace_replies'] = (int) db_value("SELECT manage_workspace_replies FROM user WHERE user_id = '" . $id . "'");
        }

        $rights['replies'] = ws_rights_team_replies($role, true, $user['manage_workspace_replies'] ?? 0);
    }

    return $cache[$key] = $rights;
}

/**
 * Is an account in the team: staff (roles 0-2), or a basic user holding
 * user.manage_workspace, unless its profile takes it out. Pure.
 *
 * @param int   $role
 * @param mixed $manage_workspace the stored column
 * @param bool  $excluded         ws_profiles.excluded
 * @return bool
 */
function ws_rights_is_member($role, $manage_workspace, $excluded)
{
    return !$excluded && (((int) $role < 3) || !empty($manage_workspace));
}

/**
 * Which of these accounts are in the team, as ws_rights() answers for one,
 * in one query however many are asked. An account that is not there is not.
 *
 * @param int[] $user_ids
 * @return array user id => bool
 */
function ws_members_among($user_ids)
{
    $ids = array_values(array_unique(array_filter(array_map('intval', (array) $user_ids), function ($id) {
        return $id > 0;
    })));

    if (empty($ids)) {
        return array();
    }

    $out = array_fill_keys($ids, false);

    if (!ws_ready()) {
        return $out;
    }

    foreach ((array) db_items("SELECT u.user_id, u.user_role, u.manage_workspace, p.excluded
        FROM user u
        LEFT JOIN ws_profiles p ON p.user_id = u.user_id
        WHERE u.user_id IN (" . implode(',', $ids) . ")") as $row) {
        $out[(int) $row['user_id']] = ws_rights_is_member($row['user_role'], $row['manage_workspace'], (int) $row['excluded'] === 1);
    }

    return $out;
}

/**
 * Whether user.manage_workspace_replies is there (step 11.0.179).
 *
 * @return bool
 */
function ws_team_replies_column()
{
    return function_exists('pg_schema_has') && pg_schema_has('user', 'manage_workspace_replies');
}

/**
 * Whether a member may add, change and delete the team's saved replies:
 * roles 0-2 by their role, a role-3 member by user.manage_workspace_replies.
 * Without membership there is no right.
 *
 * @param int   $role
 * @param bool  $member
 * @param mixed $column the stored manage_workspace_replies value
 * @return bool
 */
function ws_rights_team_replies($role, $member, $column)
{
    if (!$member) {
        return false;
    }

    return ((int) $role < 3) || ((int) $column === 1);
}

/**
 * The rights of an account known only by its id.
 *
 * @param int $user_id
 * @return array
 */
function ws_rights_for_id($user_id)
{
    $user_id = (int) $user_id;

    $row = db_item("SELECT user_id AS id, user_role AS role FROM user WHERE user_id = '" . $user_id . "'");

    if (!is_array($row)) {
        return ws_rights(array('id' => 0));
    }

    return ws_rights($row);
}

/**
 * A reader with every right a record's tag asks for named: one that is
 * missing is a right the reader does not have, a missing role a User's and a
 * missing id nobody's. ws_rights_for_id() names the Workspace's own rights
 * alone; those on the site's modules are ws_viewer_rights()'s. Pure.
 *
 * @param array $viewer ws_viewer(), ws_rights() or a part of them
 * @return array
 */
function ws_viewer_filled($viewer)
{
    return (array) $viewer + array(
        'id'           => 0,
        'role'         => 3,
        'member'       => false,
        'assign'       => false,
        'board'        => false,
        'settings'     => false,
        'replies'      => false,
        'ecommerce'    => false,
        'contacts'     => false,
        'erp'          => false,
        'erp_cash'     => false,
        'erp_readonly' => false,
        'forms'        => false,
        'calendars'    => false,
        'users'        => false,
        'emails'       => false,
        'designs'      => false,
    );
}

/**
 * ws_rights_for_id() for several accounts, in one query: ws_rights() is
 * handed what it would read for each and decides as ever.
 *
 * @param int[] $user_ids
 * @return array user id => rights; an account that is not there has none
 */
function ws_rights_for_ids($user_ids)
{
    $out = array();

    foreach ((array) $user_ids as $user_id) {
        if ((int) $user_id > 0) {
            $out[(int) $user_id] = null;
        }
    }

    if ($out && ws_ready()) {
        foreach ((array) db_items("SELECT u.user_id AS id, u.user_role AS role, u.manage_workspace, u.manage_workspace_assign, u.manage_workspace_board,
                u.manage_workspace_settings" . (ws_team_replies_column() ? ', u.manage_workspace_replies' : '') . ", COALESCE(p.excluded, 0) AS workspace_excluded
            FROM user u
            LEFT JOIN ws_profiles p ON p.user_id = u.user_id
            WHERE u.user_id IN (" . implode(',', array_keys($out)) . ")") as $row) {
            $out[(int) $row['id']] = ws_rights($row);
        }
    }

    foreach ($out as $user_id => $rights) {
        $out[$user_id] = $rights ?? ws_rights(array('id' => 0));
    }

    return $out;
}

/**
 * The departments in use an account leads: whose people it may give work to,
 * whose board and plan it reads and changes. An archived department gives its
 * lead no rights over people; its own tasks stay with the lead
 * (ws_lead_task_departments()).
 *
 * @param int $user_id
 * @return int[]
 */
function ws_lead_departments($user_id)
{
    static $cache = array();

    $user_id = (int) $user_id;
    $key = ws_person_key($user_id);

    if (!isset($cache[$key])) {
        $cache[$key] = array_map('intval', (array) db_values("SELECT m.department_id FROM ws_department_members m
            INNER JOIN ws_departments d ON d.id = m.department_id
            WHERE m.user_id = '" . $user_id . "' AND m.is_lead = 1 AND d.archived = 0"));
    }

    return $cache[$key];
}

/**
 * The departments whose own tasks an account sees and edits as their lead,
 * archived ones included: a department in the archive keeps its tasks. Never
 * asked for a right over people.
 *
 * @param int $user_id
 * @return int[]
 */
function ws_lead_task_departments($user_id)
{
    static $cache = array();

    $user_id = (int) $user_id;
    $key = ws_person_key($user_id);

    if (!isset($cache[$key])) {
        $cache[$key] = array_map('intval', (array) db_values("SELECT department_id FROM ws_department_members
            WHERE user_id = '" . $user_id . "' AND is_lead = 1"));
    }

    return $cache[$key];
}

/**
 * The people in the departments in use an account leads, the account itself
 * left out.
 *
 * @param int $user_id
 * @return int[]
 */
function ws_led_people($user_id)
{
    $departments = ws_lead_departments($user_id);

    if (empty($departments)) {
        return array();
    }

    return array_map('intval', (array) db_values("SELECT DISTINCT user_id FROM ws_department_members
        WHERE department_id IN (" . implode(',', $departments) . ")
        AND user_id <> '" . (int) $user_id . "'"));
}

/**
 * One channel row.
 *
 * @param int $channel_id
 * @return array|null
 */
function ws_channel($channel_id)
{
    $held = &ws_channel_rows_held();

    if (isset($held[(int) $channel_id])) {
        return $held[(int) $channel_id];
    }

    // Looked for with others, and not there.
    if (ws_row_ahead('channel', $channel_id) === null) {
        return null;
    }

    $row = db_item("SELECT * FROM ws_channels WHERE id = '" . (int) $channel_id . "'");

    return is_array($row) ? $row : null;
}

/**
 * The channel rows ws_channel() answers from for the rest of the request;
 * empty unless a screen filled it (ws_channels_hold()).
 *
 * @return array id => row, by reference
 */
function &ws_channel_rows_held()
{
    static $rows = array();

    return $rows;
}

/**
 * The rows read ahead of a list of inbox lines (rows_ahead.php):
 * kind => (id => row, null for one that is not there); empty otherwise.
 *
 * @return array by reference
 */
function &ws_rows_ahead_store()
{
    static $store = array();

    return $store;
}

/**
 * One row read ahead.
 *
 * @param string $kind
 * @param int    $id
 * @return mixed|false the row, null when it was asked for and is not there,
 *                     false when it was not read ahead: the caller reads it
 */
function ws_row_ahead($kind, $id)
{
    $store = &ws_rows_ahead_store();

    return (isset($store[$kind]) && array_key_exists((int) $id, $store[$kind])) ? $store[$kind][(int) $id] : false;
}

/**
 * Several channel rows in one query.
 *
 * @param int[] $channel_ids
 * @return array id => row; an id with no channel is left out
 */
function ws_channels_by_ids($channel_ids)
{
    $held = &ws_channel_rows_held();
    $out = array();
    $wanted = array();

    foreach ((array) $channel_ids as $channel_id) {
        $channel_id = (int) $channel_id;

        if (isset($held[$channel_id])) {
            $out[$channel_id] = $held[$channel_id];
        } elseif ($channel_id > 0) {
            $wanted[$channel_id] = $channel_id;
        }
    }

    if ($wanted) {
        foreach ((array) db_items("SELECT * FROM ws_channels WHERE id IN (" . implode(',', $wanted) . ")") as $row) {
            $out[(int) $row['id']] = $row;
        }
    }

    return $out;
}

/**
 * Reads the channels a screen is about to ask one by one, and the
 * membership of the account (or of several) in each, in two queries: ws_channel() and
 * ws_channel_membership() then answer from them. Only for a request that
 * changes no channel, since a held row is not read again.
 *
 * @param int[]     $channel_ids
 * @param int|int[] $user_ids
 * @return void
 */
function ws_channels_hold($channel_ids, $user_ids)
{
    $user_ids = array_map('intval', (array) $user_ids);
    $rows = $user_ids ? ws_channels_by_ids($channel_ids) : array();

    if (!$rows) {
        return;
    }

    $held = &ws_channel_rows_held();
    $held = $rows + $held;

    $members = &ws_channel_membership_rows();
    $prefix = (int) ($GLOBALS['ws_membership_generation'] ?? 0) . ':';

    // A channel the account is not in has no row: held as none.
    foreach ($user_ids as $user_id) {
        foreach (array_keys($rows) as $channel_id) {
            $members[$prefix . $channel_id . ':' . ws_person_key($user_id)] = null;
        }
    }

    foreach ((array) db_items("SELECT * FROM ws_channel_members
        WHERE user_id IN (" . implode(',', $user_ids) . ") AND channel_id IN (" . implode(',', array_keys($rows)) . ")") as $row) {
        $members[$prefix . (int) $row['channel_id'] . ':' . ws_person_key($row['user_id'])] = $row;
    }
}

/**
 * The membership rows read in this request.
 *
 * @return array "generation:channel:ws_person_key()" => row or null, by reference
 */
function &ws_channel_membership_rows()
{
    static $rows = array();

    return $rows;
}

/**
 * The membership row of one account in one channel.
 *
 * @param int $channel_id
 * @param int $user_id
 * @return array|null
 */
function ws_channel_membership($channel_id, $user_id)
{
    $cache = &ws_channel_membership_rows();

    // The generation moves whenever the request changes a membership, so a
    // row written a moment ago is never answered from before it existed.
    $key = (int) ($GLOBALS['ws_membership_generation'] ?? 0) . ':' . (int) $channel_id . ':' . ws_person_key($user_id);

    if (!array_key_exists($key, $cache)) {
        $row = db_item("SELECT * FROM ws_channel_members
            WHERE channel_id = '" . (int) $channel_id . "' AND user_id = '" . (int) $user_id . "'");

        $cache[$key] = is_array($row) ? $row : null;
    }

    return $cache[$key];
}

/**
 * Forgets the cached membership rows, after the request changed one.
 */
function ws_channel_membership_forget()
{
    $GLOBALS['ws_membership_generation'] = ($GLOBALS['ws_membership_generation'] ?? 0) + 1;
}

/**
 * Has this person opened a private channel for inspection?
 *
 * An administrator does not read private channels in passing. Opening one is
 * a deliberate act that leaves a line in the channel itself and in the
 * activity log (ws_channel_audit_open()); the session then remembers it for
 * as long as it lasts.
 *
 * It counts for the session's own person, in a page: nobody else read for in
 * the same call has it, and a request's viewer (ws_ai_viewer()) never does,
 * whoever's browser carries the request.
 *
 * A channel a member of staff is in is never open to inspection by another:
 * staff read the private rooms of the people they are responsible for, not
 * each other's. The answer follows the membership as it is now, so a room
 * opened for inspection closes again when a member of staff joins it.
 *
 * @param int   $channel_id
 * @param array $viewer
 * @return bool
 */
function ws_audit_open($channel_id, $viewer)
{
    $id = (int) ($viewer['id'] ?? 0);

    if (($id <= 0) || ((int) ($viewer['role'] ?? 3) >= 3) || !empty($viewer['of_request']) || ws_request_carried()) {
        return false;
    }

    return ((int) ($_SESSION['sessionuserid'] ?? 0) === $id)
        && !empty($_SESSION['software']['ws_audit'][(int) $channel_id])
        && !ws_channel_has_staff($channel_id);
}

/**
 * Is a member of staff (roles 0-2) in the channel?
 *
 * @param int $channel_id
 * @return bool
 */
function ws_channel_has_staff($channel_id)
{
    static $cache = array();

    $channel_id = (int) $channel_id;
    $generation = (int) ($GLOBALS['ws_membership_generation'] ?? 0) . '.' . (int) ($GLOBALS['ws_person_asks'] ?? 0);

    if (!isset($cache[$channel_id]) || ($cache[$channel_id][0] !== $generation)) {
        $count = (int) db_value("SELECT COUNT(*) FROM ws_channel_members m
            JOIN user u ON u.user_id = m.user_id
            WHERE m.channel_id = '" . $channel_id . "' AND u.user_role < 3");

        $cache[$channel_id] = array($generation, $count > 0);
    }

    return $cache[$channel_id][1];
}

/**
 * May this person open the private channel for inspection? Staff only, a
 * channel they are not in, and one no other member of staff is in.
 *
 * @param array $rights
 * @param array $channel
 * @return bool
 */
function ws_can_audit_channel($rights, $channel)
{
    if (!$rights['member'] || ($rights['role'] >= 3) || !is_array($channel) || ($channel['kind'] !== 'private')) {
        return false;
    }

    if (ws_channel_membership($channel['id'], $rights['id'])) {
        return false;
    }

    return !ws_channel_has_staff($channel['id']);
}

/**
 * May an answer written in this place draw on what the channel holds? All of
 * it where only the person who asked reads the answer. Else the place
 * itself, the channel whose readers read it with its discussions, and the
 * public channels, which everybody in the team reads; with somebody from
 * outside the team among the readers, the place alone. The answer of a
 * flow's job may be read in more places (also): all of them are asked.
 *
 * @param array $place   ws_ai_answer_place()
 * @param array $channel
 * @return bool
 */
function ws_answer_draws_on($place, $channel)
{
    $id = (int) ($channel['id'] ?? 0);

    foreach ((array) ($place['also'] ?? array()) as $other) {
        if (!ws_answer_draws_on($other, $channel)) {
            return false;
        }
    }

    if (!empty($place['alone']) || (($id > 0) && ($id === (int) $place['channel']))) {
        return true;
    }

    if (!empty($place['outsider'])) {
        return ($id > 0) && ($id === (int) $place['told']);
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/frame.php');

    $read = (($channel['kind'] ?? '') === 'thread') ? ws_thread_parent_channel($channel) : $channel;

    return is_array($read) && ((($read['kind'] ?? '') === 'public')
        || (((int) $place['told'] > 0) && ((int) ($read['id'] ?? 0) === (int) $place['told'])));
}

/**
 * Is this the reader of a request whose answer others read as well
 * (ws_ai_asker())? Pure.
 *
 * @param array $rights
 * @return bool
 */
function ws_viewer_answers_others($rights)
{
    return isset($rights['answers_in']) && empty($rights['answers_in']['alone']);
}

/**
 * A reader held to what a second person reads as well: an assistant's job
 * for one person, done by the application of another (api_assist_jobs.php).
 *
 * @param array $both   owner (api_load_owner()), channel (read without the
 *                      second one: the job's own, 0 for none)
 * @param array $viewer ws_viewer() of the first
 * @return array
 */
function ws_viewer_with($both, $viewer)
{
    return array('both' => array('viewer' => ws_viewer((array) $both['owner']), 'channel' => (int) $both['channel'])) + $viewer;
}

/**
 * May this person read the channel? For the reader of a request
 * (ws_ai_asker()): and may the answer draw on it.
 *
 * @param array $rights
 * @param array $channel
 * @return bool
 */
function ws_can_read_channel($rights, $channel)
{
    if (!$rights['member'] || !is_array($channel)) {
        return false;
    }

    if (isset($rights['both']) && ((int) $channel['id'] !== $rights['both']['channel']) && !ws_can_read_channel($rights['both']['viewer'], $channel)) {
        return false;
    }

    // The Site keeper reads no channel, the one it writes its cards in
    // included: what a member writes there is no duty and no order.
    if (pg_user_id_is_keeper($rights['id'] ?? 0)) {
        return false;
    }

    if (isset($rights['answers_in']) && !ws_answer_draws_on($rights['answers_in'], $channel)) {
        return false;
    }

    if ($channel['kind'] === 'public') {
        return true;
    }

    // A discussion (threads.php) is read by the people in it, while they
    // read the channel it is about; it is never opened for inspection.
    if ($channel['kind'] === 'thread') {
        $parent = function_exists('ws_thread_parent_channel') ? ws_thread_parent_channel($channel) : null;

        return $parent && ws_channel_membership($channel['id'], $rights['id']) && ws_can_read_channel($rights, $parent);
    }

    // The room of a mailbox kept in no channel (mail_room.php) is read by
    // the people chosen on the mailbox; it is never opened for inspection.
    if ($channel['kind'] === 'mailbox') {
        return (bool) ws_channel_membership($channel['id'], $rights['id']);
    }

    // A direct message (direct.php) is read by its two people while direct
    // messages are on; it is never opened for inspection (below).
    if ($channel['kind'] === 'direct') {
        return ws_direct_can_read($rights, $channel);
    }

    // A talk with an assistant (assistant_talk.php) is read by its one
    // person while they may use the assistants; never opened for inspection.
    if ($channel['kind'] === 'assistant') {
        return ws_talk_can_read($rights, $channel);
    }

    if (ws_channel_membership($channel['id'], $rights['id'])) {
        return true;
    }

    return ($rights['role'] < 3) && ws_audit_open($channel['id'], $rights);
}

/**
 * Reads the person's membership of the channels among these rows that it
 * opens (private ones, a guest's, a mailbox's room) in one query, before
 * ws_can_read_channel() asks it for each of them.
 *
 * @param array   $rights
 * @param array[] $channels ws_channels rows
 */
function ws_channels_can_read_ahead($rights, $channels)
{
    $rows = &ws_channel_membership_rows();
    $prefix = (int) ($GLOBALS['ws_membership_generation'] ?? 0) . ':';
    $suffix = ':' . ws_person_key($rights['id'] ?? 0);
    $wanted = array();

    foreach (empty($rights['member']) ? array() : (array) $channels as $channel) {
        if (is_array($channel) && in_array((string) $channel['kind'], array('private', 'guest', 'mailbox'), true) && !array_key_exists($prefix . (int) $channel['id'] . $suffix, $rows)) {
            $wanted[(int) $channel['id']] = (int) $channel['id'];
        }
    }

    if (empty($wanted)) {
        return;
    }

    // A channel the person is not in has no row: kept as none.
    foreach ($wanted as $channel_id) {
        $rows[$prefix . $channel_id . $suffix] = null;
    }

    foreach ((array) db_items("SELECT * FROM ws_channel_members
        WHERE channel_id IN (" . implode(',', $wanted) . ") AND user_id = '" . (int) $rights['id'] . "'") as $row) {
        $rows[$prefix . (int) $row['channel_id'] . $suffix] = $row;
    }
}

/**
 * May this person write in the channel? Reading a private channel for
 * inspection does not make the reader a participant.
 *
 * @param array $rights
 * @param array $channel
 * @return bool
 */
function ws_can_post_channel($rights, $channel)
{
    // The Site keeper writes in the one channel it reports to and reads none.
    if (is_array($channel) && pg_user_id_is_keeper($rights['id'] ?? 0)) {
        return $rights['member'] && ((int) ($rights['report_channel'] ?? 0) > 0) && ((int) $rights['report_channel'] === (int) $channel['id'])
            && ((int) $channel['archived_at'] === 0);
    }

    if (!ws_can_read_channel($rights, $channel) || ((int) $channel['archived_at'] > 0)) {
        return false;
    }

    if ($channel['kind'] === 'public') {
        return true;
    }

    // Nothing is posted into a mailbox's own room: its mail is answered on
    // the E-mails screen, by whoever ws_mail_can_answer() lets.
    if ($channel['kind'] === 'mailbox') {
        return false;
    }

    // A direct message turns read only once the other person has left the
    // team (direct.php).
    if ($channel['kind'] === 'direct') {
        return ws_direct_can_post($rights, $channel);
    }

    // A talk with an assistant is written in by its one person, as it is read.
    if ($channel['kind'] === 'assistant') {
        return ws_talk_can_post($rights, $channel);
    }

    // Nothing is written in a discussion of an archived channel.
    if (($channel['kind'] === 'thread') && ((int) (ws_thread_parent_channel($channel)['archived_at'] ?? 1) > 0)) {
        return false;
    }

    return (bool) ws_channel_membership($channel['id'], $rights['id']);
}

/**
 * The channels among these the reader reads, each asked of
 * ws_can_read_channel(). The rows and the reader's memberships of the private
 * ones are read in one query each, however many channels are asked, and no
 * row is held: safe in a request that changes a channel.
 *
 * @param array $viewer
 * @param int[] $channel_ids
 * @return array channel id => row, null for one the reader does not read; a
 *               channel that is gone is left out
 */
function ws_channels_readable($viewer, $channel_ids)
{
    $rows = ws_channels_by_ids($channel_ids);

    ws_channels_can_read_ahead($viewer, $rows);

    foreach ($rows as $id => $row) {
        $rows[$id] = ws_can_read_channel($viewer, $row) ? $row : null;
    }

    return $rows;
}

/**
 * May this person rename, archive, convert and manage the members of the
 * channel? Its owner, and staff - of a private channel only while they are
 * in it.
 *
 * @param array $rights
 * @param array $channel
 * @return bool
 */
function ws_can_manage_channel($rights, $channel)
{
    if (!$rights['member'] || !is_array($channel)) {
        return false;
    }

    // A mailbox's own room is renamed with the mailbox and takes its members
    // from the mailbox's settings: nobody manages it as a channel.
    if ($channel['kind'] === 'mailbox') {
        return false;
    }

    // A direct message is its two people's and takes messages only: it has
    // no settings, members or tools to manage.
    if ($channel['kind'] === 'direct') {
        return false;
    }

    // A talk with an assistant is one person's and takes messages only: it
    // is never renamed, archived, shared or given members.
    if ($channel['kind'] === 'assistant') {
        return false;
    }

    if ((int) $channel['owner_user_id'] === (int) $rights['id']) {
        return true;
    }

    if ($rights['role'] >= 3) {
        return false;
    }

    return ($channel['kind'] === 'public') || (bool) ws_channel_membership($channel['id'], $rights['id']);
}

/**
 * The people a task is assigned to.
 *
 * @param int $task_id
 * @return int[]
 */
function ws_task_assignee_ids($task_id)
{
    $ahead = ws_row_ahead('task_people', $task_id);

    if ($ahead !== false) {
        return $ahead;
    }

    return array_map('intval', (array) db_values("SELECT user_id FROM ws_task_assignees
        WHERE task_id = '" . (int) $task_id . "' ORDER BY assigned_at, user_id"));
}

/**
 * May this person see the task?
 *
 * A task posted in a channel is as visible as the channel; one with no
 * channel belongs to the people on it, the department's leads and whoever
 * holds the board. An answer others read (ws_ai_asker()) draws on the task
 * it is written on and on those of the channels it may draw on.
 *
 * @param array $rights
 * @param array $task
 * @param int[]|null $assignees  known already, to spare a query in a list
 * @return bool
 */
function ws_can_see_task($rights, $task, $assignees = null)
{
    if (!$rights['member'] || !is_array($task)) {
        return false;
    }

    if (isset($rights['both']) && (((int) $task['channel_id'] <= 0) || ((int) $task['channel_id'] !== $rights['both']['channel']))
        && !ws_can_see_task($rights['both']['viewer'], $task, $assignees)) {
        return false;
    }

    if (isset($rights['answers_in']) && ((int) $task['id'] !== (int) $rights['answers_in']['task'])) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/answer_readers.php');

        if (((int) $task['channel_id'] > 0) ? !ws_answer_tells_of($rights, (int) $task['channel_id']) : ws_viewer_answers_others($rights)) {
            return false;
        }
    }

    if ((int) $task['creator_id'] === (int) $rights['id']) {
        return true;
    }

    if ($assignees === null) {
        $assignees = ws_task_assignee_ids($task['id']);
    }

    if (in_array((int) $rights['id'], $assignees, true)) {
        return true;
    }

    if ((int) $task['channel_id'] > 0) {
        return ws_can_read_channel($rights, ws_channel($task['channel_id']));
    }

    if ($rights['board']) {
        return true;
    }

    return ((int) $task['department_id'] > 0) && in_array((int) $task['department_id'], ws_lead_task_departments($rights['id']), true);
}

/**
 * May this person change the task - its status, dates, text and people?
 *
 * @param array $rights
 * @param array $task
 * @param int[]|null $assignees
 * @return bool
 */
function ws_can_edit_task($rights, $task, $assignees = null)
{
    if (!ws_can_see_task($rights, $task, $assignees)) {
        return false;
    }

    if ($assignees === null) {
        $assignees = ws_task_assignee_ids($task['id']);
    }

    if (((int) $task['creator_id'] === (int) $rights['id']) || in_array((int) $rights['id'], $assignees, true)) {
        return true;
    }

    if ($rights['assign'] || ($rights['role'] < 3)) {
        return true;
    }

    return ((int) $task['department_id'] > 0) && in_array((int) $task['department_id'], ws_lead_task_departments($rights['id']), true);
}

/**
 * May this person override a clash with somebody's leave on this task?
 *
 * @param array $viewer
 * @param int   $department_id
 * @return bool
 */
function ws_may_override($viewer, $department_id)
{
    return $viewer['board'] || ($viewer['role'] < 3)
        || (((int) $department_id > 0) && in_array((int) $department_id, ws_lead_departments($viewer['id']), true));
}

/**
 * May this person hand work to these people?
 *
 * Everyone may take work on themselves. Handing it to somebody else needs the
 * assign right - or leading a department every one of the others belongs to.
 *
 * @param array $rights
 * @param int[] $user_ids
 * @return bool
 */
function ws_can_assign_to($rights, $user_ids)
{
    return $rights['member']
        && !array_diff(array_map('intval', (array) $user_ids), ws_assignable_ids($rights, $user_ids));
}

/**
 * Those of these people this person may hand work to (ws_can_assign_to()),
 * for a list that offers them.
 *
 * @param array $rights
 * @param int[] $user_ids
 * @return int[]
 */
function ws_assignable_ids($rights, $user_ids)
{
    if (!$rights['member']) {
        return array();
    }

    $user_ids = array_values(array_unique(array_map('intval', (array) $user_ids)));
    $own = array((int) $rights['id']);

    if ($rights['assign'] || !array_diff($user_ids, $own)) {
        return $user_ids;
    }

    return array_values(array_intersect($user_ids, array_merge($own, ws_led_people($rights['id']))));
}

/**
 * Whose board may this person see? True for everyone, or the ids of the
 * people whose rows they may read: their own and those of the departments
 * they lead.
 *
 * @param array $rights
 * @return true|int[]
 */
function ws_board_scope($rights)
{
    if ($rights['board']) {
        return true;
    }

    return array_values(array_unique(array_merge(array((int) $rights['id']), ws_led_people($rights['id']))));
}

// ── Direct messages (direct.php) ─────────────────────────────────────
// What ws_can_read_channel() and ws_can_post_channel() ask of a direct
// message lives here, so the panel frame (frame.php) finds it without the
// module.

/**
 * Does ws_channels.kind know "direct" (step 11.0.294)? Files land before
 * the upgrade runs: until then direct messages stay silent.
 *
 * @return bool
 */
function ws_direct_ready()
{
    static $ready = null;

    if ($ready === null) {
        $ready = ws_ready() && (strpos(pg_schema_column_type('ws_channels', 'kind'), "'direct'") !== false);
    }

    return $ready;
}

/**
 * Are direct messages on: the kind is there and the chat is on. The
 * Workspace's switch is not asked.
 *
 * @return bool
 */
function ws_direct_on()
{
    if (!ws_direct_ready()) {
        return false;
    }

    if (!function_exists('pg_chat_enabled')) {
        require_once(PG_FUNCTIONS_DIR . '/chat.php');
    }

    return pg_chat_enabled();
}

/**
 * Is this channel row a direct message? Pure.
 *
 * @param array|null $channel
 * @return bool
 */
function ws_channel_is_direct($channel)
{
    return is_array($channel) && ((string) ($channel['kind'] ?? '') === 'direct');
}

/**
 * Who reads a direct message: one of its two people, of the team, while
 * direct messages are on and no application is calling (over the API only
 * the person's own session, ws_direct_api_caller_passes()). Never an
 * inspection. Pure.
 *
 * @param bool $team   the reader is of the team
 * @param bool $on     ws_direct_on()
 * @param bool $by_app an application calls (!ws_direct_api_caller_passes())
 * @param bool $in     the reader is one of its two people
 * @return bool
 */
function ws_direct_read_verdict($team, $on, $by_app, $in)
{
    return $team && $on && !$by_app && $in;
}

/**
 * Who writes in a direct message: a reader, while it is not archived and
 * the other person is still of the team; once they left, the talk is read
 * only. Pure.
 *
 * @param bool $reads      ws_direct_read_verdict()
 * @param bool $archived   the row is archived
 * @param bool $other_team the other person is of the team
 * @return bool
 */
function ws_direct_post_verdict($reads, $archived, $other_team)
{
    return $reads && !$archived && $other_team;
}

/**
 * Does the caller pass a direct message's gate? The panel does; over the
 * API only the person's own team devices session (POST /auth/login), and
 * only in a route that opened the direct-message reads
 * (ws_direct_api_reach(), api_direct.php). An application key and an OAuth
 * connection never pass, so no MCP tool reaches one. Pure.
 *
 * @param bool $app_calling an API caller is behind the request (api_current_app())
 * @param bool $own_session it is the person's own team devices session
 * @param bool $route_open  the route opened the direct-message reads
 * @return bool
 */
function ws_direct_api_caller_passes($app_calling, $own_session, $route_open)
{
    return !$app_calling || ($own_session && $route_open);
}

/**
 * Whether the current API route reads direct messages for the person's own
 * session: set by the routes that do (ws_api_direct_reads_open()), false
 * for every other route, so a write or an application's read keeps
 * refusing one.
 *
 * @param bool|null $open the new state; null reads it
 * @return bool
 */
function ws_direct_api_reach($open = null)
{
    static $reach = false;

    if ($open !== null) {
        $reach = (bool) $open;
    }

    return $reach;
}

/**
 * May this person read the direct message (ws_can_read_channel())?
 *
 * @param array $rights
 * @param array $channel ws_channels row of kind direct
 * @return bool
 */
function ws_direct_can_read($rights, $channel)
{
    $app = function_exists('api_current_app') && (api_current_app() !== null);
    $device = function_exists('api_current_device') ? api_current_device() : null;
    $own = is_array($device) && ((int) ($device['oauth_client_id'] ?? 0) <= 0);
    $by_app = !ws_direct_api_caller_passes($app, $own, ws_direct_api_reach());

    return ws_direct_read_verdict(!empty($rights['member']), ws_direct_on(), $by_app,
        (bool) ws_channel_membership((int) $channel['id'], (int) $rights['id']));
}

/**
 * May this person write in the direct message (ws_can_post_channel())?
 *
 * @param array $rights
 * @param array $channel ws_channels row of kind direct
 * @return bool
 */
function ws_direct_can_post($rights, $channel)
{
    if (!ws_direct_can_read($rights, $channel)) {
        return false;
    }

    $other = ws_direct_other_id($channel, (int) $rights['id']);

    return ws_direct_post_verdict(true, (int) ($channel['archived_at'] ?? 0) > 0, ($other > 0) && ws_direct_reachable($other));
}

/**
 * May somebody be written to: of the team, and the account not disabled. A
 * disabled account keeps its rights, so they alone would let a message go to
 * a person who can no longer sign in to read it.
 *
 * @param int $user_id
 * @return bool
 */
function ws_direct_reachable($user_id)
{
    return ws_rights_for_id($user_id)['member'] && !pg_user_id_is_disabled($user_id);
}

/**
 * The other person of a direct message.
 *
 * @param array $channel
 * @param int   $user_id one of its two people
 * @return int 0 when there is none
 */
function ws_direct_other_id($channel, $user_id)
{
    return (int) db_value("SELECT user_id FROM ws_channel_members
        WHERE channel_id = '" . (int) $channel['id'] . "' AND user_id <> '" . (int) $user_id . "'
        ORDER BY user_id LIMIT 1");
}

/**
 * The address that opens the direct message between two accounts
 * (workspace.php?direct=N) while direct messages are on, whatever the
 * Workspace's switch, and both are of the team; '' otherwise, when the chat
 * keeps the talk. The chat's doors (?with=N, chat_open) ask it, so a talk
 * between two people of the team opens in the Workspace's frame.
 *
 * @param int $viewer_id the signed-in person
 * @param int $user_id   the other person
 * @return string
 */
function ws_direct_url_for($viewer_id, $user_id)
{
    $viewer_id = (int) $viewer_id;
    $user_id = (int) $user_id;

    if (($viewer_id <= 0) || ($user_id <= 0) || ($viewer_id === $user_id) || !ws_ready() || !ws_direct_on()) {
        return '';
    }

    if (!ws_rights_for_id($viewer_id)['member'] || !ws_rights_for_id($user_id)['member']) {
        return '';
    }

    return OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/workspace.php?direct=' . $user_id;
}

/**
 * The messages of the person's direct messages they have not read, for the
 * Workspace row's count: one COUNT(*), 0 while direct messages are off.
 *
 * @param int $user_id
 * @return int
 */
function ws_direct_unread_count($user_id)
{
    $user_id = (int) $user_id;

    if (($user_id <= 0) || !ws_direct_on()) {
        return 0;
    }

    return (int) db_value("SELECT COUNT(*) FROM ws_channel_members m
        INNER JOIN ws_channels c ON c.id = m.channel_id AND c.kind = 'direct'
        INNER JOIN ws_messages msg ON msg.channel_id = c.id AND msg.id > m.last_read_id AND msg.deleted_at = 0
            AND msg.sender_kind <> 'system' AND NOT (msg.sender_kind = 'user' AND msg.sender_id = '" . $user_id . "')"
            // A group of files counts once, by its head, as in a channel.
            . ws_file_group_counted_sql('msg')
            // A message deleted for oneself is no longer there to read.
            . ws_unread_hidden_sql($user_id, 'msg') . "
        WHERE m.user_id = '" . $user_id . "'"
        // Only a talk the list draws (ws_directs_for()): one whose other
        // person's account was deleted left their membership with it, and
        // the list leaves it out.
        . ws_direct_listed_sql('c', $user_id));
}

/**
 * The condition that keeps a direct message the person's list draws
 * (ws_directs_for()): another person in it whose account is still there.
 * Appended to a WHERE on the talk's ws_channels row. Pure.
 *
 * @param string $alias   the ws_channels table's alias
 * @param int    $user_id the reader
 * @return string
 */
function ws_direct_listed_sql($alias, $user_id)
{
    return " AND EXISTS (SELECT 1 FROM ws_channel_members o INNER JOIN user ou ON ou.user_id = o.user_id
            WHERE o.channel_id = " . (string) $alias . ".id AND o.user_id <> '" . (int) $user_id . "')";
}

/**
 * The condition that leaves out of a count of the person's unread messages
 * the ones they deleted for themselves (ws_message_hides): no view of the
 * conversation shows them (ws_message_payloads()), so no count promises
 * them. Appended to a WHERE on ws_messages; empty before the table exists.
 *
 * @param int    $user_id
 * @param string $alias the ws_messages table's alias, or '' for none
 * @return string
 */
function ws_unread_hidden_sql($user_id, $alias = '')
{
    static $ready = null;

    if ($ready === null) {
        $ready = function_exists('pg_schema_has') && pg_schema_has('ws_message_hides');
    }

    return ws_unread_hidden_condition($ready, $user_id, $alias);
}

/**
 * The SQL of ws_unread_hidden_sql(). Pure.
 *
 * @param bool   $ready   the table exists
 * @param int    $user_id
 * @param string $alias   the ws_messages table's alias, or '' for none
 * @return string
 */
function ws_unread_hidden_condition($ready, $user_id, $alias = '')
{
    $user_id = (int) $user_id;

    if (!$ready || ($user_id <= 0)) {
        return '';
    }

    $table = ((string) $alias !== '') ? (string) $alias : 'ws_messages';

    return " AND NOT EXISTS (SELECT 1 FROM ws_message_hides hd WHERE hd.message_id = " . $table . ".id AND hd.user_id = '" . $user_id . "')";
}

// ── Talks with an assistant (assistant_talk.php) ─────────────────────
// What ws_can_read_channel() and ws_can_post_channel() ask of a talk lives
// here, so the panel frame finds it without the module.

/**
 * The two assistants the product itself brings, by the tag
 * ws_ai_requests.agent uses: Pinegrap AI and Claude. Read only where a model
 * assistant has no part; what lists a talk's assistants asks
 * ws_talk_assistants(). Pure.
 *
 * @return string[]
 */
function ws_talk_assistants_own()
{
    return array('ai', 'claude');
}

/**
 * The assistants a person can talk with, by the tag ws_ai_requests.agent
 * uses: Pinegrap AI, Claude, then every active model assistant whose test
 * holds ("model:<id>"). The one list the Assistant column, the Workspace's
 * Assistants group, a note's question and the daily digest read. The two
 * first are listed whether or not they are switched on
 * (ws_talk_assistant_on()).
 *
 * @return string[]
 */
function ws_talk_assistants()
{
    return array_merge(ws_talk_assistants_own(), array_keys(ws_talk_model_rows()));
}

/**
 * The model assistants a person can talk with, by handle. One query, and
 * none while no model assistant passed its test (ws_model_test_passed());
 * read anew when a running request asks its rights again.
 *
 * @return array[] "model:<id>" => id, handle, name, avatar, app_id
 */
function ws_talk_model_rows()
{
    static $rows = null;
    static $read_at = 0;

    $asks = (int) ($GLOBALS['ws_person_asks'] ?? 0);

    if (($rows !== null) && ($read_at === $asks)) {
        return $rows;
    }

    $rows = array();
    $read_at = $asks;

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/model_test.php');

    if (!ws_model_test_passed('') || !pg_schema_has('ws_agents', 'door_secret_sealed')) {
        return $rows;
    }

    foreach ((array) db_items("SELECT id, kind, handle, name, avatar, app_id, provider FROM ws_agents
        WHERE kind = 'model' AND status = 'active' AND app_id > 0 ORDER BY handle") as $row) {
        $key = 'model:' . (int) $row['id'];

        if (ws_model_test_passed($key)) {
            $rows[$key] = $row;
        }
    }

    return $rows;
}

/**
 * The model assistant a talk's tag names. Pure.
 *
 * @param string $assistant ws_channels.assistant
 * @return int ws_agents.id; 0 for any other tag
 */
function ws_talk_model_id($assistant)
{
    return preg_match('/^model:([1-9][0-9]{0,9})$/D', (string) $assistant, $match) ? (int) $match[1] : 0;
}

/**
 * Is the tag one a talk may carry: Pinegrap AI's, Claude's or a model
 * assistant's? Says nothing of whether it can be asked now
 * (ws_talk_assistant_on()): the talk of a removed one keeps its tag. Pure.
 *
 * @param string $assistant
 * @return bool
 */
function ws_talk_assistant_known($assistant)
{
    return in_array((string) $assistant, ws_talk_assistants_own(), true) || (ws_talk_model_id($assistant) > 0);
}

/**
 * Why the talk of a model assistant takes no new line: '' while it can be
 * asked, and for the two others, whose talk closes with them.
 *
 * @param string $assistant ws_channels.assistant
 * @return string
 */
function ws_talk_closed_reason($assistant)
{
    $id = ws_talk_model_id($assistant);

    if (($id === 0) || ws_talk_assistant_on($assistant)) {
        return '';
    }

    $row = pg_schema_has('ws_agents', 'door_secret_sealed')
        ? db_item("SELECT status, app_id FROM ws_agents WHERE id = '" . $id . "' AND kind = 'model'") : null;

    return ws_talk_closed_sentence($row ? (array) $row : null);
}

/**
 * The sentence of ws_talk_closed_reason() from the assistant's row. Pure but
 * for lang().
 *
 * @param array|null $row status, app_id; null for one that was removed
 * @return string
 */
function ws_talk_closed_sentence($row)
{
    if (!$row) {
        return lang('This assistant was removed. The conversation stays here to read; nothing new can be asked.');
    }

    if (((string) $row['status'] !== 'active') || ((int) $row['app_id'] <= 0)) {
        return lang('This assistant is switched off. The conversation stays here to read; nothing new can be asked.');
    }

    return lang('This assistant has to pass its test again. The conversation stays here to read; nothing new can be asked until then.');
}

/**
 * Does the schema know talks with an assistant (step 11.0.323): the kind
 * "assistant", the channel's assistant column and the person's switch?
 * Files land before the upgrade runs: until then the talk stays silent.
 *
 * @return bool
 */
function ws_talk_ready()
{
    static $ready = null;

    if ($ready === null) {
        $ready = ws_ready() && (strpos(pg_schema_column_type('ws_channels', 'kind'), "'assistant'") !== false)
            && pg_schema_has('ws_channels', 'assistant') && pg_schema_has('user', 'use_assistants');
    }

    return $ready;
}

/**
 * Is this channel row a talk with an assistant? Pure.
 *
 * @param array|null $channel
 * @return bool
 */
function ws_channel_is_assistant_talk($channel)
{
    return is_array($channel) && ((string) ($channel['kind'] ?? '') === 'assistant');
}

/**
 * Can the assistant be asked now: Pinegrap AI's or Claude's own switch on
 * the config row, or a model assistant's place in ws_talk_model_rows(). The
 * switches are read here rather than through the module's ws_ai_config() /
 * ws_claude_config(), which the panel frame does not load.
 *
 * @param string $assistant ai | claude | model:<id>
 * @return bool
 */
function ws_talk_assistant_on($assistant)
{
    static $row = null;
    static $read_at = 0;

    if (ws_talk_model_id($assistant) > 0) {
        return isset(ws_talk_model_rows()[(string) $assistant]);
    }

    $column = array('ai' => 'ws_ai_enabled', 'claude' => 'ws_claude_enabled')[(string) $assistant] ?? '';

    if (($column === '') || !pg_schema_has('config', $column)) {
        return false;
    }

    $asks = (int) ($GLOBALS['ws_person_asks'] ?? 0);

    if (($row === null) || ($read_at !== $asks)) {
        $read_at = $asks;
        $names = array_values(array_filter(array('ws_ai_enabled', 'ws_claude_enabled'), function ($name) {
            return pg_schema_has('config', $name);
        }));

        $row = (array) db_item("SELECT " . implode(', ', $names) . " FROM config LIMIT 1");
    }

    return ((int) ($row[$column] ?? 0)) === 1;
}

/**
 * May this person use the assistants: their switch "May use assistants"
 * (user.use_assistants), on unless it was switched off for them. The one
 * answer every place asks: the panel's button, the talks' gates, a
 * channel's naming of an assistant, the Studio's Assistant tab and the
 * dashboard's Assistant card (core/assistant-right.md). Before the schema
 * step has added the column everybody may, as before it. A user row that
 * carries the column already (validate_user()'s) is read without a query;
 * otherwise one query a person and request.
 *
 * @param int|array $user a user id, or a user row with id
 * @return bool
 */
function ws_user_may_use_assistants($user)
{
    static $cache = array();

    $stored = (is_array($user) && array_key_exists('use_assistants', $user)) ? $user['use_assistants'] : null;
    $user_id = (int) (is_array($user) ? ($user['id'] ?? 0) : $user);

    if ($user_id <= 0) {
        return false;
    }

    $key = ws_person_key($user_id);

    // A row that carries the column says it without a query, and the
    // answer is kept: a later question by the id alone asks none either.
    if ($stored !== null) {
        $cache[$key] = ws_assistants_right_verdict(true, $stored);

        return $cache[$key];
    }

    if (array_key_exists($key, $cache)) {
        return $cache[$key];
    }

    if (!pg_schema_has('user', 'use_assistants')) {
        return ws_assistants_right_verdict(false, null);
    }

    if (!array_key_exists($key, $cache)) {
        $cache[$key] = ws_assistants_right_verdict(true, db_value("SELECT use_assistants FROM user WHERE user_id = '" . $user_id . "'"));
    }

    return $cache[$key];
}

/**
 * The switch's answer from what the user row holds: yes before the column
 * exists, else yes only for the stored value 1. Pure.
 *
 * @param bool  $has_column user.use_assistants exists
 * @param mixed $stored     the row's value
 * @return bool
 */
function ws_assistants_right_verdict($has_column, $stored)
{
    return !$has_column || ((string) $stored === '1');
}

/**
 * The sentence that stands in place of an assistant's writing box for a
 * person whose switch is off.
 *
 * @return string
 */
function ws_assistants_off_note()
{
    return lang('Assistants are switched off for your account. An administrator can switch them on.');
}

/**
 * Who reads a talk with an assistant: its one person, of the team, while
 * they may use the assistants, the assistant is switched on and no
 * application is calling (over the API only the person's own session in a
 * route that opened the reads, ws_talk_api_reach()). Never an inspection,
 * never anybody else. Pure.
 *
 * @param bool $team    the reader is of the team
 * @param bool $may_use ws_user_may_use_assistants() of the reader
 * @param bool $on      ws_talk_assistant_on() of the talk's assistant; true
 *                      for a model assistant's, whose talk stays readable
 * @param bool $by_app  an application calls
 * @param bool $own     the reader is the talk's one person
 * @return bool
 */
function ws_talk_read_verdict($team, $may_use, $on, $by_app, $own)
{
    return $team && $may_use && $on && !$by_app && $own;
}

/**
 * Who writes in a talk with an assistant: its reader, while the row is not
 * archived. Pure.
 *
 * @param bool $reads    ws_talk_read_verdict()
 * @param bool $archived the row is archived
 * @return bool
 */
function ws_talk_post_verdict($reads, $archived)
{
    return $reads && !$archived;
}

/**
 * Whether the current API route reads talks with an assistant for the
 * person's own session: set by a route that does, false for every other
 * route, so an application's read and every other route keep refusing one.
 *
 * @param bool|null $open the new state; null reads it
 * @return bool
 */
function ws_talk_api_reach($open = null)
{
    static $reach = false;

    if ($open !== null) {
        $reach = (bool) $open;
    }

    return $reach;
}

/**
 * The talk an assistant's answer is being written into: set around the one
 * write of an answer or a refusal to a request of that talk
 * (ws_talk_answering(), assistant_talk_ask.php), so the asker's gate holds
 * while the assistant's application calls; 0 at every other moment, when an
 * application's read or write keeps refusing every talk.
 *
 * @param int|null $channel_id the talk; 0 closes it; null reads it
 * @return int
 */
function ws_talk_answer_reach($channel_id = null)
{
    static $reach = 0;

    if ($channel_id !== null) {
        $reach = max(0, (int) $channel_id);
    }

    return $reach;
}

/**
 * May this person read the talk with an assistant (ws_can_read_channel())?
 *
 * @param array $rights
 * @param array $channel ws_channels row of kind assistant
 * @return bool
 */
function ws_talk_can_read($rights, $channel)
{
    if (!ws_talk_ready()) {
        return false;
    }

    $app = function_exists('api_current_app') && (api_current_app() !== null);
    $device = function_exists('api_current_device') ? api_current_device() : null;
    $own_session = is_array($device) && ((int) ($device['oauth_client_id'] ?? 0) <= 0);
    // The assistant's answer to its person's request is written through
    // that person (ws_talk_answering()), whoever calls.
    $answering = ((int) ($channel['id'] ?? 0) > 0) && (ws_talk_answer_reach() === (int) $channel['id']);
    $by_app = !$answering && !ws_direct_api_caller_passes($app, $own_session, ws_talk_api_reach());
    $me = (int) $rights['id'];
    $assistant = (string) ($channel['assistant'] ?? '');

    return ws_talk_read_verdict(!empty($rights['member']), ws_user_may_use_assistants($me),
        (ws_talk_model_id($assistant) > 0) || ws_talk_assistant_on($assistant), $by_app,
        // Its person made it and is its one member.
        ($me > 0) && ((int) ($channel['created_by'] ?? 0) === $me) && (bool) ws_channel_membership((int) $channel['id'], $me));
}

/**
 * May this person write in the talk with an assistant (ws_can_post_channel())?
 * Nobody writes in one whose assistant cannot be asked any more
 * (ws_talk_closed_reason()).
 *
 * @param array $rights
 * @param array $channel ws_channels row of kind assistant
 * @return bool
 */
function ws_talk_can_post($rights, $channel)
{
    return ws_talk_post_verdict(ws_talk_can_read($rights, $channel) && ws_talk_assistant_on((string) ($channel['assistant'] ?? '')),
        (int) ($channel['archived_at'] ?? 0) > 0);
}
