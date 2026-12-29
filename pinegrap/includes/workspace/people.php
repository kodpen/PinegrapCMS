<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the team: who is in it, how they are shown, the departments
 * they belong to and how much of a day each of them has.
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

// The functions the panel's frame calls live in frame.php, loaded on every
// panel page without the rest of the module.
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/frame.php');

/**
 * The SQL condition that picks the team out of the user table: staff, and the
 * basic users holding the gate, minus anyone whose profile excludes them and
 * any disabled account (core/user-disabled.md: it signs nobody in, so it
 * would be offered for work and mentions nobody can answer).
 * Expects the user table as "u" and the profile LEFT JOINed as "p".
 *
 * @param bool|null $has_disabled whether user.user_disabled_at is there; null asks the schema
 * @return string
 */
function ws_team_condition($has_disabled = null)
{
    return ws_settings_candidates_condition($has_disabled) . " AND (p.excluded IS NULL OR p.excluded = 0)";
}

/**
 * The SQL condition of everybody who could be in the team, the ones taken out
 * of it on Team and working hours included: staff and the basic users holding
 * the gate, of an enabled account. Expects the user table as "u".
 *
 * @param bool|null $has_disabled whether user.user_disabled_at is there; null asks the schema
 * @return string
 */
function ws_settings_candidates_condition($has_disabled = null)
{
    if ($has_disabled === null) {
        $has_disabled = function_exists('pg_user_has_disabled_at') && pg_user_has_disabled_at();
    }

    return "((u.user_role < 3) OR (u.manage_workspace = 1))" . ($has_disabled ? " AND (u.user_disabled_at = 0)" : '');
}

/**
 * The name a person is shown by: the contact's name, the username otherwise.
 *
 * @param array $row first_name, last_name, username, business_country (the
 *                   contact's, for the order of the names)
 * @return string
 */
function ws_display_name($row)
{
    $name = pg_person_name($row['first_name'] ?? '', $row['last_name'] ?? '', $row['business_country'] ?? '');

    return ($name !== '') ? $name : (string) ($row['username'] ?? '');
}

/**
 * The picture a person is shown with, in the order the dashboard uses:
 * the contact's uploaded file, the contact's image address, the default.
 *
 * @param array $row image, image_file_id, image_file_name, image_file_timestamp
 * @return string
 */
function ws_avatar_url($row)
{
    if (((int) ($row['image_file_id'] ?? 0) > 0) && ((string) ($row['image_file_name'] ?? '') !== '')) {
        return pg_file_stamped_address(PATH, $row['image_file_name'], $row['image_file_timestamp'] ?? 0);
    }

    if ((string) ($row['image'] ?? '') !== '') {
        return pg_contact_image_address($row['image']);
    }

    // No picture: the letters of the name (includes/fn/contacts.php).
    if (function_exists('pg_initials_avatar_url')) {
        return pg_initials_avatar_url(pg_initials($row['first_name'] ?? '', $row['last_name'] ?? '', $row['username'] ?? ''), ws_avatar_kind($row), (string) ($row['id'] ?? ''));
    }

    return PATH . SOFTWARE_DIRECTORY . '/assets/images/person1.png';
}

/**
 * A person's letters and the tone they are drawn in (includes/fn/contacts.php),
 * for the panel's Avatar; the same seed as their picture of letters.
 *
 * @param array $row first_name, last_name, username, id
 * @return array initials, tone
 */
function ws_avatar_letters($row)
{
    $initials = function_exists('pg_initials') ? pg_initials($row['first_name'] ?? '', $row['last_name'] ?? '', $row['username'] ?? '') : '?';

    return function_exists('pg_avatar_letters') ? pg_avatar_letters($initials, (string) ($row['id'] ?? '')) : array('initials' => $initials, 'tone' => 0);
}

/**
 * What a person's picture is: their own (photo), the letters of their name
 * in the address book (contact), or the letters of a login that has no name
 * yet (user) - drawn as a square, so the missing name shows.
 *
 * @param array $row image, image_file_id, image_file_name, first_name, last_name
 * @return string photo | contact | user
 */
function ws_avatar_kind($row)
{
    if ((((int) ($row['image_file_id'] ?? 0) > 0) && ((string) ($row['image_file_name'] ?? '') !== '')) || ((string) ($row['image'] ?? '') !== '')) {
        return 'photo';
    }

    return ((trim((string) ($row['first_name'] ?? '')) !== '') || (trim((string) ($row['last_name'] ?? '')) !== '')) ? 'contact' : 'user';
}

/**
 * Online, away or offline, from the panel's heartbeat (the same thresholds
 * the chat uses).
 *
 * @param int $timestamp
 * @return string
 */
function ws_presence($timestamp)
{
    $timestamp = (int) $timestamp;

    if ($timestamp <= 0) {
        return 'offline';
    }

    $ago = time() - $timestamp;

    if ($ago < 120) {
        return 'online';
    }

    return ($ago < 1200) ? 'away' : 'offline';
}

/**
 * The columns every people query selects.
 *
 * @return string
 */
function ws_people_select()
{
    return "SELECT
            u.user_id AS id,
            u.user_role AS role,
            u.user_username AS username,
            u.user_online_timestamp AS online_timestamp,
            c.first_name,
            c.last_name,
            c.business_country,
            c.image,
            c.file_id AS image_file_id,
            f.name AS image_file_name,
            f.timestamp AS image_file_timestamp,
            p.title AS title,
            p.day_minutes AS day_minutes,
            p.workdays AS workdays,
            u.timezone AS timezone" . (ws_person_status_ready() ? ",
            p.status AS status" : "") . "
        FROM user u
        LEFT JOIN contacts c ON c.id = u.user_contact
        LEFT JOIN files f ON f.id = c.file_id
        LEFT JOIN ws_profiles p ON p.user_id = u.user_id";
}

/**
 * The short form of a person the screens and the API hand around.
 *
 * @param array $row a ws_people_select() row
 * @return array
 */
function ws_person_brief($row)
{
    return array(
        'id'       => (int) $row['id'],
        'name'     => ws_display_name($row),
        'username' => (string) $row['username'],
        'role'     => (int) $row['role'],
        'title'    => (string) ($row['title'] ?? ''),
        'avatar'   => ws_avatar_url($row),
        'avatar_kind' => ws_avatar_kind($row),
        'presence' => ws_presence($row['online_timestamp'] ?? 0),
        'status'   => ws_person_status_brief($row),
        // Live in a call now (ws_people_in_call()): told to colleagues
        // beside the status, never whom with.
        'in_call'  => isset(ws_people_in_call()[(int) $row['id']]),
    ) + ws_avatar_letters($row);
}

/**
 * The people live in a call anywhere on the site now, read once a request.
 * Nothing is asked while no call is live (the stamp of calls.php): a site
 * where nobody is in a call pays one file check.
 *
 * @return array user id => true
 */
function ws_people_in_call()
{
    static $ids = null;

    if ($ids !== null) {
        return $ids;
    }

    $ids = array();

    if (!function_exists('ws_calls_live_somewhere') || !ws_calls_live_somewhere() || !ws_calls_ready()) {
        return $ids;
    }

    $ids = pg_person_in_call_ids((array) db_items("SELECT m.user_id, m.left_at, c.state
        FROM ws_calls c
        INNER JOIN ws_call_members m ON m.call_id = c.id AND m.left_at = 0
        WHERE c.state = 'live' AND m.user_id > 0"));

    return $ids;
}

/**
 * Saves the signed-in person's own status (pg_person_status_save_check(): a
 * team member, their own, a kind, a note of one line, an end); no kind
 * clears it. An end is counted in the person's zone, and sleeping ends with
 * their quiet hours. Reached from the panel's own session, the person's team
 * devices session and their own OAuth connection (POST /workspace/status,
 * api_person_status.php); never from an application's key.
 *
 * @param array $viewer  ws_viewer()
 * @param array $request kind, note, end, until
 * @return array ok, value (pg_person_status_present()), error, field
 */
function ws_person_status_save($viewer, $request)
{
    $check = ws_person_status_save_check($viewer, $request);

    if (!$check['ok']) {
        return array('ok' => false, 'value' => null, 'error' => $check['error'], 'field' => $check['field']);
    }

    $json = ($check['value'] === null) ? null : json_encode($check['value']);

    db_q("INSERT INTO ws_profiles (user_id, status, updated_at) VALUES (?, ?, ?)
        ON DUPLICATE KEY UPDATE status = VALUES(status)", array($check['user_id'], $json, time()));

    return array('ok' => true, 'value' => $check['present'], 'error' => '', 'field' => '');
}

/**
 * The check ws_person_status_save() makes, shared with the API's dry run: the
 * column, the person's own, and the input read in their zone.
 *
 * @param array $viewer  ws_viewer()
 * @param array $request kind, note, end, until, and an optional user_id
 * @return array ok, user_id, value (stored form), present, error, field
 */
function ws_person_status_save_check($viewer, $request)
{
    if (!ws_person_status_ready()) {
        return array('ok' => false, 'user_id' => 0, 'value' => null, 'present' => null, 'error' => lang('The database has not been upgraded yet.'), 'field' => '');
    }

    $user_id = (int) ($viewer['id'] ?? 0);
    $zone = ws_person_status_zone_name(($user_id > 0) ? (string) db_value("SELECT timezone FROM user WHERE user_id = '" . $user_id . "'") : '');
    $quiet = (function_exists('ws_quiet_hours_get') && ($user_id > 0)) ? ws_quiet_hours_get($user_id) : null;
    $now = time();
    $check = pg_person_status_save_check($viewer, is_array($request) ? $request : array(), $now, $zone, is_array($quiet) ? $quiet['end'] : null);
    $check['present'] = $check['ok'] ? pg_person_status_present($check['value'], $now, $zone) : null;

    return $check;
}

/**
 * The panel's screen for changing this person's account, for a reader who
 * may change it - the rule edit_user.php applies: an administrator anyone, a
 * designer or manager only somebody of a lower role. '' for everybody else.
 *
 * @param array $viewer
 * @param array $person a brief
 * @return string
 */
function ws_person_edit_url($viewer, $person)
{
    $mine = (int) ($viewer['role'] ?? 3);
    $theirs = (int) ($person['role'] ?? 3);

    if (($mine > 2) || ((int) ($person['id'] ?? 0) <= 0) || !empty($person['gone']) || (($mine > 0) && ($mine >= $theirs))) {
        return '';
    }

    return OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/edit_user.php?id=' . (int) $person['id'];
}

/**
 * Whether somebody with the Workspace settings right may change a person's
 * row on Workspace Settings (title, working day, taken out of the team).
 * Nobody changes an account of a higher rank than their own: Administrator
 * (0) above Designer (1) above Manager (2) above a basic user (3). Taking an
 * administrator out of the team would shut them out of every Workspace
 * screen, this one included.
 *
 * @param int $viewer_role
 * @param int $person_role
 * @return bool
 */
function ws_settings_may_edit_person($viewer_role, $person_role)
{
    return (int) $person_role >= min(3, max(0, (int) $viewer_role));
}

/**
 * Everyone in the team, by name.
 *
 * @return array[] briefs, keyed by nothing
 */
function ws_team_members()
{
    static $cache = null;

    if ($cache !== null) {
        return $cache;
    }

    $rows = (array) db_items(ws_people_select() . "
        WHERE " . ws_team_condition() . "
        ORDER BY c.first_name, c.last_name, u.user_username
        LIMIT 1000");

    $cache = array();

    foreach ($rows as $row) {
        $cache[] = ws_person_brief($row);
    }

    return $cache;
}

/**
 * The team's ids.
 *
 * @return int[]
 */
function ws_team_ids()
{
    $ids = array();

    foreach (ws_team_members() as $person) {
        $ids[] = (int) $person['id'];
    }

    return $ids;
}

/**
 * The disabled accounts among these ids (user.user_disabled_at); none
 * before the column is there.
 *
 * @param int[] $user_ids
 * @return int[]
 */
function ws_disabled_ids($user_ids)
{
    $ids = array();

    foreach ((array) $user_ids as $user_id) {
        if ((int) $user_id > 0) {
            $ids[(int) $user_id] = (int) $user_id;
        }
    }

    if (!$ids || !function_exists('pg_user_has_disabled_at') || !pg_user_has_disabled_at()) {
        return array();
    }

    return array_map('intval', (array) db_values("SELECT user_id FROM user
        WHERE user_id IN (" . implode(',', $ids) . ") AND user_disabled_at > 0"));
}

/**
 * Is this account part of the team?
 *
 * @param int $user_id
 * @return bool
 */
function ws_is_team_member($user_id)
{
    return in_array((int) $user_id, ws_team_ids(), true);
}

/**
 * The people a record names after a save, of those sent: members of the team,
 * and whoever the record names already though they are no longer on it, so
 * that a record of somebody who left can still be changed and never passes to
 * somebody else unasked. Pure.
 *
 * @param mixed $asked the ids sent
 * @param int[] $named the ids the record names now, none for a new one
 * @param int[] $team  ws_team_ids()
 * @return array people (int[]), refused (int[]: neither on the team nor named)
 */
function ws_people_asked($asked, $named, $team)
{
    $out = array('people' => array(), 'refused' => array());
    $named = array_map('intval', (array) $named);

    foreach ((array) $asked as $user_id) {
        $user_id = (int) $user_id;

        if ($user_id <= 0) {
            continue;
        }

        $kept = in_array($user_id, $team, true) || in_array($user_id, $named, true);
        $out[$kept ? 'people' : 'refused'][$user_id] = $user_id;
    }

    return array('people' => array_values($out['people']), 'refused' => array_values($out['refused']));
}

/**
 * The people a record names who are not in the team now, as the forms draw
 * them beside the team.
 *
 * @param int[] $user_ids
 * @return array[] ws_people() briefs
 */
function ws_people_left($user_ids)
{
    return array_values(ws_people(array_diff(array_map('intval', (array) $user_ids), ws_team_ids())));
}

/**
 * Briefs for a set of accounts, keyed by id. Accounts that left the team are
 * still named - their old messages keep a sender.
 *
 * @param int[] $user_ids
 * @return array
 */
function ws_people($user_ids)
{
    static $cache = array();

    $wanted = array();

    foreach ((array) $user_ids as $user_id) {
        $user_id = (int) $user_id;

        if (($user_id > 0) && !isset($cache[$user_id])) {
            $wanted[$user_id] = $user_id;
        }
    }

    if (!empty($wanted)) {
        foreach ((array) db_items(ws_people_select() . " WHERE u.user_id IN (" . implode(',', $wanted) . ")") as $row) {
            $cache[(int) $row['id']] = ws_person_brief($row);
        }

        foreach ($wanted as $user_id) {
            if (!isset($cache[$user_id]) && pg_user_id_is_keeper($user_id)) {
                require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_actor.php');
                $cache[$user_id] = ws_site_keeper_brief();
            }

            if (!isset($cache[$user_id])) {
                $cache[$user_id] = array(
                    'id'       => $user_id,
                    'name'     => lang('Former member'),
                    'username' => '',
                    'role'     => 3,
                    'title'    => '',
                    'avatar'   => function_exists('pg_initials_avatar_url') ? pg_initials_avatar_url('?', 'user') : PATH . SOFTWARE_DIRECTORY . '/assets/images/person1.png',
                    'avatar_kind' => 'user',
                    'initials' => '?',
                    'tone'     => 0,
                    'presence' => 'offline',
                    // No account behind it any more: nothing to open.
                    'gone'     => true,
                );
            }
        }
    }

    $out = array();

    foreach ((array) $user_ids as $user_id) {
        $user_id = (int) $user_id;

        if (isset($cache[$user_id])) {
            $out[$user_id] = $cache[$user_id];
        }
    }

    return $out;
}

/**
 * The username a log line or a record's maker is written with: an account's,
 * "Site keeper" for the keeper, '' for one that is not there.
 *
 * @param int $user_id
 * @return string
 */
function ws_account_username($user_id)
{
    return pg_user_id_is_keeper($user_id) ? lang('Site keeper') : (string) db_value("SELECT user_username FROM user WHERE user_id = '" . (int) $user_id . "'");
}

/**
 * One person's name.
 *
 * @param int $user_id
 * @return string
 */
function ws_person_name($user_id)
{
    $people = ws_people(array($user_id));

    return isset($people[(int) $user_id]) ? $people[(int) $user_id]['name'] : '';
}

/**
 * The departments, with their members when asked.
 *
 * @param bool $with_members
 * @param bool $include_archived
 * @return array[]
 */
function ws_departments($with_members = false, $include_archived = false)
{
    $rows = (array) db_items("SELECT * FROM ws_departments"
        . ($include_archived ? '' : " WHERE archived = 0")
        . " ORDER BY sort, name");

    $out = array();

    foreach ($rows as $row) {
        $department = array(
            'id'         => (int) $row['id'],
            'name'       => (string) $row['name'],
            'color'      => (string) $row['color'],
            'channel_id' => (int) $row['channel_id'],
            'archived'   => ((int) $row['archived'] === 1),
        );

        if ($with_members) {
            $department['members'] = array();
            $department['leads'] = array();
        }

        $out[(int) $row['id']] = $department;
    }

    if ($with_members && !empty($out)) {
        foreach ((array) db_items("SELECT department_id, user_id, is_lead, is_primary FROM ws_department_members
            WHERE department_id IN (" . implode(',', array_keys($out)) . ")") as $member) {

            $department_id = (int) $member['department_id'];

            $out[$department_id]['members'][] = (int) $member['user_id'];

            if ((int) $member['is_lead'] === 1) {
                $out[$department_id]['leads'][] = (int) $member['user_id'];
            }
        }
    }

    return $out;
}

/**
 * One department.
 *
 * @param int $department_id
 * @return array|null
 */
function ws_department($department_id)
{
    $row = db_item("SELECT * FROM ws_departments WHERE id = '" . (int) $department_id . "'");

    return is_array($row) ? $row : null;
}

/**
 * The people in a department.
 *
 * @param int $department_id
 * @return int[]
 */
function ws_department_member_ids($department_id)
{
    return array_map('intval', (array) db_values("SELECT user_id FROM ws_department_members
        WHERE department_id = '" . (int) $department_id . "'"));
}

/**
 * The departments one person is in, primary first.
 *
 * @param int $user_id
 * @return int[]
 */
function ws_user_department_ids($user_id)
{
    return array_map('intval', (array) db_values("SELECT department_id FROM ws_department_members
        WHERE user_id = '" . (int) $user_id . "'
        ORDER BY is_primary DESC, department_id"));
}

/**
 * The departments of several people, as ws_user_department_ids() gives each.
 *
 * @param int[] $user_ids
 * @return array user id => department ids, primary first; empty for none
 */
function ws_users_department_ids($user_ids)
{
    $user_ids = array_values(array_unique(array_map('intval', (array) $user_ids)));
    $out = array_fill_keys($user_ids, array());

    if (!empty($user_ids)) {
        foreach ((array) db_items("SELECT user_id, department_id FROM ws_department_members
            WHERE user_id IN (" . implode(',', $user_ids) . ")
            ORDER BY is_primary DESC, department_id") as $row) {
            $out[(int) $row['user_id']][] = (int) $row['department_id'];
        }
    }

    return $out;
}

/**
 * How much of a day a person has, and which days they work.
 *
 * @param int $user_id
 * @return array day_minutes, workdays (Monday = bit 0)
 */
function ws_capacity($user_id)
{
    $kept = &ws_capacities_kept();
    $user_id = (int) $user_id;

    if (!isset($kept[$user_id])) {
        $kept[$user_id] = ws_capacity_of(db_item("SELECT day_minutes, workdays FROM ws_profiles WHERE user_id = '" . $user_id . "'"));
    }

    return $kept[$user_id];
}

/**
 * Reads the days of several people in one query, before ws_capacity() is
 * asked for each of them.
 *
 * @param int[] $user_ids
 */
function ws_capacities_ahead($user_ids)
{
    $kept = &ws_capacities_kept();
    $wanted = array_diff(array_unique(array_map('intval', (array) $user_ids)), array_keys($kept));

    if (empty($wanted)) {
        return;
    }

    // Somebody with no profile has the default day.
    foreach ($wanted as $user_id) {
        $kept[$user_id] = ws_capacity_of(null);
    }

    foreach ((array) db_items("SELECT user_id, day_minutes, workdays FROM ws_profiles WHERE user_id IN (" . implode(',', $wanted) . ")") as $row) {
        $kept[(int) $row['user_id']] = ws_capacity_of($row);
    }
}

/**
 * The days ws_capacity() read in this request.
 *
 * @return array user id => day_minutes, workdays; by reference
 */
function &ws_capacities_kept()
{
    static $kept = array();

    return $kept;
}

/**
 * The day a profile gives, the site's default where it says none. Pure.
 *
 * @param array|null $row day_minutes, workdays of ws_profiles
 * @return array day_minutes, workdays
 */
function ws_capacity_of($row)
{
    $day = (is_array($row) && ((int) $row['day_minutes'] > 0)) ? (int) $row['day_minutes'] : (int) WS_DAY_MINUTES;
    $week = (is_array($row) && ((int) $row['workdays'] > 0)) ? (int) $row['workdays'] : (int) WS_WORKDAYS;

    return array(
        'day_minutes' => max(0, min(1440, $day)),
        'workdays'    => ($week & 127) ?: 31,
    );
}

/**
 * A number of minutes as the planning screens say it: "1 h 30 min", its
 * spaces no-break so it never wraps.
 *
 * @param int $minutes
 * @return string
 */
function ws_minutes_label($minutes)
{
    $minutes = max(0, (int) $minutes);
    $hours = (int) floor($minutes / 60);
    $rest = $minutes % 60;

    if ($hours === 0) {
        $label = lang(array('string' => '{var:1} min', 'vars' => $rest));
    } elseif ($rest === 0) {
        $label = lang(array('string' => '{var:1} h', 'vars' => $hours));
    } else {
        $label = lang(array('string' => '{var:1} h {var:2} min', 'vars' => array($hours, $rest)));
    }

    // No-break spaces: a narrow card never leaves the unit alone on a line.
    return str_replace(' ', "\xC2\xA0", $label);
}
