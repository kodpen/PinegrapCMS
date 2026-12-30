<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the team cards of the settings: departments (created, changed,
 * archived) and the team members' rows (job title, working day, taken out of
 * the team). The checks and the writes are here once, for the Team and
 * working hours category of the Site Settings dialog
 * (includes/settings/workspace_team.php) and for workspace_settings.php,
 * which keeps working as an address until the old screen goes.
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
 * Everybody who could be in the team, the ones taken out of it included, so
 * they can be brought back.
 *
 * @return array[] person id => brief with day_minutes, workdays, excluded
 */
function ws_settings_candidates()
{
    $candidates = array();

    foreach ((array) db_items(ws_people_select() . "
        WHERE " . ws_settings_candidates_condition() . "
        ORDER BY c.first_name, c.last_name, u.user_username
        LIMIT 1000") as $row) {
        $brief = ws_person_brief($row);
        $brief['day_minutes'] = (int) ($row['day_minutes'] ?? 0);
        $brief['workdays'] = (int) ($row['workdays'] ?? 0);
        $brief['excluded'] = false;
        $candidates[(int) $row['id']] = $brief;
    }

    if (!empty($candidates)) {
        foreach ((array) db_values("SELECT user_id FROM ws_profiles WHERE excluded = 1 AND user_id IN (" . implode(',', array_keys($candidates)) . ")") as $user_id) {
            $candidates[(int) $user_id]['excluded'] = true;
        }
    }

    return $candidates;
}

/**
 * Checks the posted team member rows and works out what to write. A row of
 * someone unknown, of a higher rank (ws_settings_may_edit_person()) or not
 * an array is skipped; an unreadable or out-of-range day is refused, and a
 * refusal stops the whole save so nothing turns into the default unasked.
 * A value equal to the default is stored as "the default", so the person
 * follows it when the default changes later. Nobody takes themselves out of
 * the team: it would lock them out of the screen they are standing on.
 * Pure but for the constants WS_DAY_MINUTES and WS_WORKDAYS.
 *
 * @param array $viewer     ['id' => int, 'role' => int]
 * @param array $candidates ws_settings_candidates()
 * @param mixed $rows       person id => ['title', 'day_hours', 'workdays' => [], 'excluded']
 * @return array ['writes' => person id => [title, day, mask, excluded], 'refused' => person id => sentence]
 */
function ws_settings_people_check($viewer, $candidates, $rows)
{
    $writes = array();
    $refused = array();

    foreach ((is_array($rows) ? $rows : array()) as $person_id => $row) {
        $person_id = (int) $person_id;

        if (!isset($candidates[$person_id]) || !is_array($row)) {
            continue;
        }

        if (!ws_settings_may_edit_person($viewer['role'], $candidates[$person_id]['role'])) {
            continue;
        }

        $day = ws_settings_minutes($row['day_hours'] ?? '', 0, 1440);

        if ($day === null) {
            $refused[$person_id] = lang(array('string' => '{var:1}: enter the hours as a number from 0 to {var:2}.', 'vars' => array(h(lang(array('string' => '{var:1}: {var:2}', 'vars' => array(lang('Hours a day'), $candidates[$person_id]['name'])))), 24)));
            continue;
        }

        if ($day === (int) WS_DAY_MINUTES) {
            $day = 0;
        }

        $mask = ws_settings_mask($row['workdays'] ?? array());

        if (($mask === (int) WS_WORKDAYS) || ($mask === 0)) {
            $mask = 0;
        }

        $writes[$person_id] = array(
            'title'    => mb_substr(trim((string) ($row['title'] ?? '')), 0, 100),
            'day'      => $day,
            'mask'     => $mask,
            'excluded' => ($person_id !== (int) $viewer['id']) && !empty($row['excluded']),
        );
    }

    return array('writes' => $writes, 'refused' => $refused);
}

/**
 * Writes the rows ws_settings_people_check() accepted. Somebody the save
 * takes out of the team stays a member of their channels; the channels they
 * own pass on (ws_channels_user_left_team()).
 *
 * @param array $writes
 * @param int   $actor_id who saves
 * @return int rows written
 */
function ws_settings_people_write($writes, $actor_id = 0)
{
    foreach ($writes as $person_id => $write) {
        $in_team = ws_user_in_team_now((int) $person_id);

        db("INSERT INTO ws_profiles (user_id, title, day_minutes, workdays, excluded, updated_at)
            VALUES ('" . (int) $person_id . "', '" . e($write['title']) . "', '" . (int) $write['day'] . "', '" . (int) $write['mask'] . "', '" . ($write['excluded'] ? 1 : 0) . "', '" . time() . "')
            ON DUPLICATE KEY UPDATE
                title = VALUES(title),
                day_minutes = VALUES(day_minutes),
                workdays = VALUES(workdays),
                excluded = VALUES(excluded),
                updated_at = VALUES(updated_at)");

        if ($in_team && !ws_user_in_team_now((int) $person_id)) {
            ws_channels_user_left_team((int) $person_id, (int) $actor_id);
        }
    }

    return count($writes);
}

/**
 * A team member's row in the Team members list: the avatar, the name, the
 * line ws_team_fold_person_line() gives, the pill "Not in the team" on one
 * taken out, "Give leave", which opens the Working calendar's add drawer with
 * the member chosen, and Edit, which opens the member's drawer
 * (ws_settings_person_drawer()). The row holds no field: the drawers do.
 *
 * @param array  $person     ws_settings_candidates() entry
 * @param string $line
 * @param bool   $give_leave the viewer may write a leave for them (ws_leave_people())
 * @return string HTML
 */
function ws_settings_person_row_html($person, $line, $give_leave = false)
{
    $drawer = 'pgset-ws-person-' . (int) $person['id'];

    return '
            <div class="pg-list-row ws-person-row">
                ' . pg_avatar_markup(array('name' => '') + $person, '', 'pg-avatar-28') . '
                <div class="pg-list-row-main">
                    <div class="pg-list-row-head pg-list-row-head-wrap"><span class="pg-list-row-title">' . h($person['name']) . '</span>'
                        . (!empty($person['excluded']) ? '<span class="pg-pill pg-tone-gray">' . h(lang('Not in the team')) . '</span>' : '') . '</div>
                    <div class="pg-list-row-text">' . h($line) . '</div>
                </div>
                <div class="d-flex align-items-center align-self-center gap-2">
                    ' . ($give_leave ? '<button type="button" class="pg-button pg-button-quiet pg-button-sm" data-bs-toggle="drawer" data-bs-target="#pgset-ws-holiday-new" aria-controls="pgset-ws-holiday-new" data-pg-ws-give-leave="' . h(ws_leave_person_value($person['id'])) . '" title="' . h(lang('Give leave')) . '" aria-label="' . h(lang(array('string' => '{var:1}: {var:2}', 'vars' => array(lang('Give leave'), $person['name'])))) . '"><i class="bi bi-airplane" aria-hidden="true"></i><span class="pg-btn-label">' . h(lang('Give leave')) . '</span></button>' : '') . '
                    <button type="button" class="pg-button pg-button-quiet pg-button-sm" data-bs-toggle="drawer" data-bs-target="#' . $drawer . '" aria-controls="' . $drawer . '" title="' . h(lang('Edit')) . '" aria-label="' . h(lang(array('string' => '{var:1}: {var:2}', 'vars' => array(lang('Edit'), $person['name'])))) . '"><i class="bi bi-pencil" aria-hidden="true"></i><span class="pg-btn-label">' . h(lang('Edit')) . '</span></button>
                </div>
            </div>';
}

/**
 * A team member's drawer: Job title, Hours a day, Working days and the
 * switch "Not in the team". The fields join the settings form by its id
 * (the drawer sits outside it) and are saved by the pane's Save; $name gives
 * a field's name (ws_people[id][x]). A higher rank's fields are shown, not
 * changed, and nobody takes themselves out of the team. Done closes it.
 *
 * @param array    $person    ws_settings_candidates() entry
 * @param array    $viewer
 * @param callable $name      function (string $field): string
 * @param string   $form      the settings form's id
 * @param bool     $in_dialog
 * @return string HTML (pg_settings_drawer())
 */
function ws_settings_person_drawer($person, $viewer, $name, $form, $in_dialog)
{
    $person_id = (int) $person['id'];
    $prefix = 'ws_person_' . $person_id;
    $day = ($person['day_minutes'] > 0) ? $person['day_minutes'] : (int) WS_DAY_MINUTES;
    $mask = ($person['workdays'] > 0) ? $person['workdays'] : (int) WS_WORKDAYS;
    $locked = !ws_settings_may_edit_person($viewer['role'], $person['role']);
    $attr = ($locked ? ' disabled' : '') . ' form="' . h($form) . '"';

    $body = '
            <div class="row gy-5">
                <div class="col-12">
                    <label class="pg-field-label" for="' . $prefix . '_title">' . h(lang('Job title')) . '</label>
                    <input class="pg-input" type="text" name="' . h($name('title')) . '" id="' . $prefix . '_title" maxlength="100" value="' . h($person['title']) . '"' . $attr . '>
                </div>
                <div class="col-12">
                    <label class="pg-field-label" for="' . $prefix . '_hours">' . h(lang('Hours a day')) . '</label>
                    <input class="pg-input" type="text" inputmode="decimal" name="' . h($name('day_hours')) . '" id="' . $prefix . '_hours" value="' . h(ws_settings_hours($day)) . '"' . $attr . '>
                </div>
                <div class="col-12">
                    <div class="pg-field-label">' . h(lang('Working days')) . '</div>
                    ' . ws_settings_days_html($name('workdays'), $mask, 'ws_p' . $person_id, lang(array('string' => '{var:1}: {var:2}', 'vars' => array(lang('Working days'), $person['name']))), $locked, $form) . '
                </div>
                <div class="col-12">
                    <div class="form-field mb-0">
                        <div class="switch"><input class="" type="checkbox" name="' . h($name('excluded')) . '" value="1" id="' . $prefix . '_out" form="' . h($form) . '"'
                            . (!empty($person['excluded']) ? ' checked' : '')
                            . ((($person_id === (int) $viewer['id']) || $locked) ? ' disabled' : '') . '></div>
                        <label class="" for="' . $prefix . '_out">' . h(lang('Not in the team')) . '</label>
                    </div>'
                    . ((($person_id === (int) $viewer['id']) && !$locked) ? '<div class="pg-field-help">' . h(lang('Nobody takes themselves out of the team.')) . '</div>' : '') . '
                </div>
            </div>';

    $foot = '<button type="button" class="pg-button pg-button-fill pg-button-sm ms-auto"' . ($in_dialog ? ' data-pgdrawer-close' : ' data-bs-dismiss="drawer"') . '>' . h(lang('Done')) . '</button>';

    // A locked drawer says why under its title: its fields look as usual
    // but take no typing.
    $line = $locked ? h(lang('This person\'s role is above yours, so their fields can only be read here.')) : '';

    return pg_settings_drawer('pgset-ws-person-' . $person_id, h($person['name']), $body, $in_dialog, $foot, $line);
}

/**
 * Checks a department save: the department exists when an id is given, the
 * name is not empty and no other active department has it.
 *
 * @param int   $department_id 0 for a new one
 * @param array $input         ['name', 'color']
 * @return array ['error' => string, 'current' => array|null, 'name' => string, 'color' => string]
 */
function ws_settings_department_check($department_id, $input)
{
    $department_id = (int) $department_id;
    $current = ($department_id > 0) ? ws_department($department_id) : null;
    $name = mb_substr(trim(preg_replace('/\s+/u', ' ', (string) ($input['name'] ?? ''))), 0, 100);
    $color = preg_match('/^#[0-9a-f]{6}$/i', (string) ($input['color'] ?? '')) ? strtolower($input['color']) : '#6c757d';
    $error = '';

    if (($department_id > 0) && !$current) {
        $error = lang('That department could not be found.');
    } elseif ($name === '') {
        $error = lang('A department needs a name.');
    } elseif ((int) db_value("SELECT COUNT(*) FROM ws_departments WHERE name = '" . e($name) . "' AND id <> '" . $department_id . "' AND archived = 0") > 0) {
        $error = lang('There is already a department with this name.');
    }

    return array('error' => $error, 'current' => $current, 'name' => $name, 'color' => $color);
}

/**
 * Writes a department ws_settings_department_check() accepted: its name and
 * colour, its members, their leads and whose own department it is (only
 * people in the team; a lead or an own department counts as a member), and
 * its channel, opened when asked for and kept up with its people.
 *
 * @param array $viewer
 * @param array $checked  ws_settings_department_check()
 * @param array $input    ['members' => [], 'leads' => [], 'primary' => [], 'create_channel']
 * @param int[] $team_ids
 * @return array ['department_id' => int, 'warning' => string]
 */
function ws_settings_department_save($viewer, $checked, $input, $team_ids)
{
    $current = $checked['current'];
    $name = $checked['name'];
    $color = $checked['color'];
    $department_id = $current ? (int) $current['id'] : 0;
    $warning = '';

    if ($current) {
        db("UPDATE ws_departments SET name = '" . e($name) . "', color = '" . e($color) . "' WHERE id = '" . $department_id . "'");
    } else {
        $sort = (int) db_value("SELECT MAX(sort) FROM ws_departments") + 1;

        db("INSERT INTO ws_departments (name, color, sort, created_at)
            VALUES ('" . e($name) . "', '" . e($color) . "', '" . $sort . "', '" . time() . "')");

        $department_id = (int) mysqli_insert_id(db::$con);
    }

    $leads = array_map('intval', (array) ($input['leads'] ?? array()));
    $primary = array_map('intval', (array) ($input['primary'] ?? array()));
    $members = array_values(array_unique(array_intersect(array_merge(array_map('intval', (array) ($input['members'] ?? array())), $leads, $primary), $team_ids)));

    // One save at a time: two of one department would each take the members of
    // the other away. One turn for every department, as somebody's own
    // department is marked across them.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/turn.php');
    $turn = pg_turn_take('ws_department_members');

    // Whoever is taken out here may have had it as their own.
    $before = array_map('intval', (array) db_values("SELECT user_id FROM ws_department_members WHERE department_id = '" . $department_id . "'"));

    $own = array();
    $rows = array();

    foreach ($members as $member_id) {
        $is_primary = in_array($member_id, $primary, true);

        // Somebody's first department is theirs until they say otherwise.
        if (!$is_primary && ((int) db_value("SELECT COUNT(*) FROM ws_department_members WHERE user_id = '" . $member_id . "' AND department_id <> '" . $department_id . "' AND is_primary = 1") === 0)) {
            $is_primary = true;
        } elseif ($is_primary) {
            $own[] = $member_id;
        }

        $rows[] = "('" . $department_id . "', '" . $member_id . "', '" . (in_array($member_id, $leads, true) ? 1 : 0) . "', '" . ($is_primary ? 1 : 0) . "')";
    }

    // The members are written in one statement and whoever left goes last, so
    // a refused write leaves the department with the people it had.
    if ($rows) {
        db("INSERT INTO ws_department_members (department_id, user_id, is_lead, is_primary) VALUES " . implode(', ', $rows) . "
            ON DUPLICATE KEY UPDATE is_lead = VALUES(is_lead), is_primary = VALUES(is_primary)");
    }

    // Nobody has two departments of their own: marking this one takes the
    // mark off the other.
    if ($own) {
        db("UPDATE ws_department_members SET is_primary = 0 WHERE user_id IN (" . implode(', ', $own) . ") AND department_id <> '" . $department_id . "'");
    }

    // Only the rows of the people in the team are replaced: the drawer lists
    // no one else, and somebody taken out of the team keeps their departments
    // for the day they are brought back.
    $replaced = ws_settings_department_replaced_where($department_id, $team_ids);

    if ($replaced !== '') {
        db("DELETE FROM ws_department_members WHERE (" . $replaced . ")" . ($members ? " AND user_id NOT IN (" . implode(', ', $members) . ")" : ''));
    }

    ws_settings_own_departments_settle(array_merge($before, $members));
    pg_turn_give($turn);

    // Nobody is taken out of the channel here: a conversation someone was
    // in stays theirs to leave.
    $channel_id = $current ? (int) $current['channel_id'] : 0;
    $channel = ($channel_id > 0) ? ws_channel($channel_id) : null;

    if (!$channel && !empty($input['create_channel'])) {
        $created = ws_channel_create($viewer, array(
            'name'          => $name,
            'kind'          => 'public',
            'topic'         => lang(array('string' => 'The {var:1} department', 'vars' => $name)),
            'department_id' => $department_id,
            'members'       => $members,
        ));

        if ($created['ok']) {
            db("UPDATE ws_departments SET channel_id = '" . (int) $created['channel_id'] . "' WHERE id = '" . $department_id . "'");
        } else {
            $warning = lang(array('string' => 'The department was saved, but its channel could not be opened: {var:1}', 'vars' => $created['error']));
        }
    } elseif ($channel && !empty($members)) {
        // The people it brought in are named in one line; an archived
        // channel gets no line but its own archiving.
        $added = ws_channel_add_members($viewer, $channel, $members, false);
        $line = ((int) $channel['archived_at'] > 0) ? '' : ws_channel_department_line($name, $added);

        if ($line !== '') {
            ws_message_system($channel['id'], $line);
        }
    }

    // The mailboxes kept in no channel that name the department as their
    // readers follow its people (mail_room.php).
    ws_mail_rooms_follow_department($department_id);

    log_activity(lang(array('string' => 'workspace department ({var:1}) was saved', 'vars' => $name)), (string) ($_SESSION['sessionusername'] ?? ''));

    return array('department_id' => $department_id, 'warning' => $warning);
}

/**
 * The department to mark as a person's own when none in use is: the first in
 * use they are in, so that somebody taken out of their own department, or
 * whose own went to the archive, is counted in the one they moved to; with
 * none in use, the first they are in unless one is marked. Pure.
 *
 * @param array[] $rows their ws_department_members rows in the departments'
 *                      order: department_id, is_primary, archived
 * @return int the department to mark, 0 to leave them as they are
 */
function ws_settings_own_department_pick($rows)
{
    $first = 0;
    $first_in_use = 0;
    $marked = false;

    foreach ((array) $rows as $row) {
        $in_use = ((int) $row['archived'] === 0);
        $own = ((int) $row['is_primary'] === 1);

        if ($own && $in_use) {
            return 0;
        }

        $marked = $marked || $own;
        $first = $first ?: (int) $row['department_id'];
        $first_in_use = $first_in_use ?: ($in_use ? (int) $row['department_id'] : 0);
    }

    return $first_in_use ?: ($marked ? 0 : $first);
}

/**
 * Gives each of these people a department of their own again after a
 * department's people changed or it went to the archive
 * (ws_settings_own_department_pick()).
 *
 * @param int[] $user_ids
 * @return void
 */
function ws_settings_own_departments_settle($user_ids)
{
    $ids = array_values(array_unique(array_filter(array_map('intval', (array) $user_ids))));

    if (empty($ids)) {
        return;
    }

    $rows = array();

    foreach ((array) db_items("SELECT m.user_id, m.department_id, m.is_primary, d.archived
        FROM ws_department_members m
        INNER JOIN ws_departments d ON d.id = m.department_id
        WHERE m.user_id IN (" . implode(',', $ids) . ")
        ORDER BY d.sort, d.name, d.id") as $row) {
        $rows[(int) $row['user_id']][] = $row;
    }

    foreach ($rows as $user_id => $own) {
        $department_id = ws_settings_own_department_pick($own);

        if ($department_id > 0) {
            db("UPDATE ws_department_members SET is_primary = (department_id = '" . $department_id . "') WHERE user_id = '" . (int) $user_id . "'");
        }
    }
}

/**
 * The rows of a department a save replaces: those of the people in the team.
 * '' when nobody is in it, so nothing is replaced. Pure.
 *
 * @param int   $department_id
 * @param int[] $team_ids
 * @return string an SQL condition on ws_department_members, or ''
 */
function ws_settings_department_replaced_where($department_id, $team_ids)
{
    $ids = array_values(array_unique(array_filter(array_map('intval', (array) $team_ids))));

    if (empty($ids)) {
        return '';
    }

    return "department_id = '" . (int) $department_id . "' AND user_id IN (" . implode(',', $ids) . ")";
}

/**
 * A department's members and leads who are in the team, the ones its drawer
 * ticks; somebody taken out of the team keeps the row but is not counted or
 * named. Pure.
 *
 * @param array $department members, leads (ws_departments(true))
 * @param int[] $team_ids
 * @return array members, leads (int[])
 */
function ws_settings_department_in_team($department, $team_ids)
{
    $team = array_map('intval', (array) $team_ids);
    $in = function ($ids) use ($team) {
        return array_values(array_intersect(array_map('intval', (array) $ids), $team));
    };

    return array('members' => $in($department['members'] ?? array()), 'leads' => $in($department['leads'] ?? array()));
}

/**
 * Moves a department to the archive, or brings it back unless another active
 * department has its name.
 *
 * @param int $department_id
 * @return array ['error' => string, 'notice' => string]; both empty for an unknown department
 */
function ws_settings_department_archive($department_id)
{
    $department = ws_department((int) $department_id);

    if (!$department) {
        return array('error' => '', 'notice' => '');
    }

    $archive = !$department['archived'];

    // Saving refuses a second active department of one name; bringing one
    // back must not make that pair either.
    if (!$archive && ((int) db_value("SELECT COUNT(*) FROM ws_departments WHERE name = '" . e($department['name']) . "' AND id <> '" . (int) $department['id'] . "' AND archived = 0") > 0)) {
        return array('error' => lang('There is already a department with this name.') . ' ' . lang('Rename one of them first.'), 'notice' => '');
    }

    db("UPDATE ws_departments SET archived = '" . ($archive ? 1 : 0) . "' WHERE id = '" . (int) $department['id'] . "'");

    if ($archive) {
        ws_settings_own_departments_settle(ws_settings_department_primary_ids((int) $department['id']));
    }

    log_activity($archive
        ? lang(array('string' => 'workspace department ({var:1}) was archived', 'vars' => $department['name']))
        : lang(array('string' => 'workspace department ({var:1}) was brought back', 'vars' => $department['name'])), (string) ($_SESSION['sessionusername'] ?? ''));

    return array('error' => '', 'notice' => $archive
        ? lang(array('string' => 'The department was archived: {var:1}. Its tasks keep it; new ones cannot choose it.', 'vars' => h($department['name']))) . ' ' . lang('Its lead keeps its tasks, but not the rights over its people.')
        : lang(array('string' => 'The department is back: {var:1}.', 'vars' => h($department['name']))));
}

/**
 * The fields a department is created or changed with: name, colour, who is
 * in it, its leads, whose own department it is and, while it has none, its
 * channel. $name gives a field's name (the old screen posts name, members[];
 * the dialog ws_dept[id][name], ws_dept[id][members][]).
 *
 * @param array|null $department
 * @param int[]      $primary_ids
 * @param array|null $channel
 * @param callable   $name function (string $field): string
 * @param string     $form a form attribute for every field, or ''
 * @return string HTML
 */
function ws_settings_department_fields($department, $primary_ids, $channel, $name, $form = '')
{
    $id = $department ? (int) $department['id'] : 0;
    $members = $department ? $department['members'] : array();
    $leads = $department ? $department['leads'] : array();
    $prefix = 'ws_d' . $id;
    $form_attr = ($form !== '') ? ' form="' . h($form) . '"' : '';

    $rows = '';

    foreach (ws_team_members() as $person) {
        $person_id = (int) $person['id'];

        $rows .= '
            <tr>
                <td>
                    <div class="form-field mb-0">
                        <input class="check" type="checkbox" name="' . h($name('members') . '[]') . '" value="' . $person_id . '" id="' . $prefix . '_m' . $person_id . '"' . $form_attr . (in_array($person_id, $members, true) ? ' checked' : '') . '>
                        <label class="" for="' . $prefix . '_m' . $person_id . '">' . h($person['name']) . ($person['title'] !== '' ? ' <span class="fg-secondary small">' . h($person['title']) . '</span>' : '') . '</label>
                    </div>
                </td>
                <td class="text-center"><input class="check" type="checkbox" name="' . h($name('leads') . '[]') . '" value="' . $person_id . '"' . $form_attr . ' aria-label="' . h(lang(array('string' => '{var:1}: {var:2}', 'vars' => array(lang('Team lead'), $person['name'])))) . '"' . (in_array($person_id, $leads, true) ? ' checked' : '') . '></td>
                <td class="text-center"><input class="check" type="checkbox" name="' . h($name('primary') . '[]') . '" value="' . $person_id . '"' . $form_attr . ' aria-label="' . h(lang(array('string' => '{var:1}: {var:2}', 'vars' => array(lang('Own department'), $person['name'])))) . '"' . (in_array($person_id, $primary_ids, true) ? ' checked' : '') . '></td>
            </tr>';
    }

    return '
            <div class="row g-3 mb-5">
                <div class="col">
                    <label class="pg-field-label" for="' . $prefix . '_name">' . h(lang('Name')) . '</label>
                    <input class="pg-input pg-input-sm" type="text" name="' . h($name('name')) . '" id="' . $prefix . '_name" maxlength="100"' . (($form === '') ? ' required' : '') . $form_attr . ' value="' . h($department ? $department['name'] : '') . '">
                </div>
                <div class="col-auto">
                    <label class="pg-field-label" for="' . $prefix . '_color">' . h(lang('Colour')) . '</label>
                    <input class="form-control form-control-color" style="--bs-control-min-height: 36px" type="color" name="' . h($name('color')) . '" id="' . $prefix . '_color"' . $form_attr . ' value="' . h($department ? $department['color'] : '#6c757d') . '">
                </div>
            </div>
            <div class="table-responsive ws-dept-people">
                <table class="table table-sm align-middle small mt-0 mb-3">
                    <thead>
                        <tr>
                            <th>' . h(lang('In the department')) . '</th>
                            <th class="text-center">' . h(lang('Team lead')) . '</th>
                            <th class="text-center">' . h(lang('Own department')) . '</th>
                        </tr>
                    </thead>
                    <tbody>' . $rows . '</tbody>
                </table>
            </div>
            <div class="pg-field-help mb-3">' . h(lang('A lead sees the department\'s board and may hand its work around and overrule a clash with leave. Somebody in several departments is counted in their own one first.')) . '</div>
            ' . ($channel ? '' : '
            <div class="form-field mb-5">
                <div class="switch"><input class="" type="checkbox" name="' . h($name('create_channel')) . '" value="1" id="' . $prefix . '_channel"' . $form_attr . ($department ? '' : ' checked') . '></div>
                <label class="" for="' . $prefix . '_channel">' . h(lang('Open a channel for the department')) . '</label>
            </div>');
}

/**
 * One department's list row: a tile in its colour, the name with the pill
 * "In the archive" on an archived one, a line of its people, leads and
 * channel, and the actions the caller draws.
 *
 * @param array  $department ws_departments(true, true) entry
 * @param array  $people_by_id
 * @param array|null $channel
 * @param string $actions HTML
 * @return string HTML
 */
function ws_settings_department_row_html($department, $people_by_id, $channel, $actions)
{
    // Counted and named as its drawer ticks them: the people in the team.
    $in_team = ws_settings_department_in_team($department, array_keys((array) $people_by_id));
    $lead_names = array();

    foreach ($in_team['leads'] as $member_id) {
        $lead_names[] = (string) ($people_by_id[$member_id]['name'] ?? '');
    }

    return '
        <div class="pg-list-row ws-settings-row">
            <span class="pg-icon-tile" style="--pg-tone: ' . h($department['color']) . '" aria-hidden="true"><i class="bi bi-diagram-3"></i></span>
            <div class="pg-list-row-main">
                <div class="pg-list-row-head pg-list-row-head-wrap"><span class="pg-list-row-title">' . h($department['name']) . '</span>'
                    . ($department['archived'] ? '<span class="pg-pill pg-tone-gray">' . h(lang('In the archive')) . '</span>' : '') . '</div>
                <div class="pg-list-row-text">'
                    . h(ws_team_fold_department_people(count($in_team['members'])))
                    . (!empty($lead_names) ? ' · ' . h(lang(array('string' => 'Lead: {var:1}', 'vars' => implode(', ', $lead_names)))) : '')
                    . ($channel ? ' · <a href="workspace.php?channel=' . (int) $channel['id'] . '">#' . h($channel['name']) . '</a>' : '') . '
                </div>
            </div>
            <div class="d-flex align-items-center gap-1 align-self-center">' . $actions . '
            </div>
        </div>';
}

/**
 * The people whose own department this is.
 *
 * @param int $department_id
 * @return int[]
 */
function ws_settings_department_primary_ids($department_id)
{
    return array_map('intval', (array) db_values("SELECT user_id FROM ws_department_members WHERE department_id = '" . (int) $department_id . "' AND is_primary = 1"));
}

/**
 * A department's drawer in the Team and working hours category of the Site
 * Settings: its fields and its Save button, which join the settings form by
 * its id (the drawer sits outside it). The button is a named submit button
 * (ws_department_save = the department id, 0 for a new one): the pane is
 * saved first, then includes/settings/workspace_team.save.php writes this
 * department. Field names carry the id, so every drawer's stay apart.
 *
 * @param array|null $department
 * @param int[]      $primary_ids
 * @param array|null $channel
 * @param string     $form      the settings form's id
 * @param bool       $in_dialog
 * @return string HTML (pg_settings_drawer())
 */
function ws_settings_department_drawer($department, $primary_ids, $channel, $form, $in_dialog)
{
    $id = $department ? (int) $department['id'] : 0;

    $body = ws_settings_department_fields($department, $primary_ids, $channel, function ($field) use ($id) {
        return 'ws_dept[' . $id . '][' . $field . ']';
    }, $form) . '
            <button type="submit" name="ws_department_save" value="' . $id . '" form="' . h($form) . '" class="pg-button pg-button-fill pg-button-sm"><i class="bi bi-check2" aria-hidden="true"></i>' . h($department ? lang('Save') : lang('Create the department')) . '</button>';

    $title = $department ? h($department['name']) : h(lang('New department'));

    return pg_settings_drawer('pgset-ws-dept-' . $id, $title, $body, $in_dialog);
}
