<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - what an assistant's permission window posts
 * (assistants_permission_window.php), checked before anything is written and
 * then written where it is kept today: the scopes of the assistant's
 * application as Application Access's Permissions tab writes them, the
 * standing permissions of the whole site (standing_site_card.php), and the
 * switch "Works only on what it is asked".
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistants_permission_window.php');

/**
 * The windows a save of the pane writes: the one whose Save was pressed, then
 * every other one something was moved in and that was shut without its Save.
 * Pure.
 *
 * @param array       $post
 * @param string|null $pressed the key of the window whose Save was pressed
 * @return string[] keys as ws_permission_window_subject() takes them
 */
function ws_permission_window_sent($post, $pressed)
{
    $of = function ($field) use ($post) {
        return is_array($post[$field] ?? null) ? $post[$field] : array();
    };
    $keys = is_string($pressed) ? array($pressed) : array();

    foreach ($of('ws_permission_was') as $key => $was) {
        $choices = $of('ws_permission')[$key] ?? null;

        if (is_array($was) && is_array($choices) && (array_intersect_key($choices, $was) != array_intersect_key($was, $choices))) {
            $keys[] = (string) $key;
        }
    }

    foreach ($of('ws_permission_asked_was') as $key => $was) {
        if (($was === '1') !== isset($of('ws_permission_asked')[$key])) {
            $keys[] = (string) $key;
        }
    }

    return array_values(array_unique($keys));
}

/**
 * Checks a window's save. Only what was moved is looked at.
 *
 * @param array      $viewer
 * @param array|null $subject ws_permission_window_subject(), read now
 * @param array      $post    was, choices (group => stop), app_id as drawn,
 *                            asked_was, asked ('1' or null)
 * @param array      $groups  api_scope_groups()
 * @return array error ('' when it may be written), field (the group), moved,
 *               asked (bool to set, null when not moved)
 */
function ws_permission_window_check($viewer, $subject, $post, $groups)
{
    $refuse = function ($error, $field = '') {
        return array('error' => $error, 'field' => $field, 'moved' => array(), 'asked' => null);
    };

    if (!$subject) {
        return $refuse(lang('That assistant could not be found.'));
    }

    if (!ws_permission_window_may($viewer, $subject['app']['owner_role'])) {
        return $refuse(lang('This application belongs to an account above yours, so only that account or one above it can change it.'));
    }

    if ((int) $post['app_id'] !== (int) $subject['app']['id']) {
        return $refuse(lang('Another application is chosen for this assistant now.'));
    }

    $moved = ws_permission_window_moved($groups, $post['was'], $post['choices']);

    if ($moved === null) {
        return $refuse(lang('Application Access does not offer this permission.'));
    }

    $kinds = ws_permission_window_kinds();

    foreach ($moved as $key => $choice) {
        // Given by who may make the change themself, for an assistant that is
        // switched on: the check of ws_standing_site_card_save(), made before
        // the scopes are written.
        if (($choice === 'alone') && (!ws_standing_site_may($viewer) || !ws_standing_ready() || !isset(ws_assistants()[$subject['leave_key']]) || !ws_change_allowed($viewer, $kinds[$key]))) {
            return $refuse(lang('You may not let this assistant make that change without asking.'), $key);
        }
    }

    $asked = null;

    if (is_string($post['asked_was']) && (($post['asked_was'] === '1') !== ($post['asked'] !== null))) {
        $asked = ($post['asked'] !== null);
        $state = ws_permission_window_asked($subject, $viewer);

        // Moved elsewhere to the same side meanwhile: nothing is left to do.
        if ($state['on'] === $asked) {
            $asked = null;
        } elseif (!$state['may']) {
            return $refuse(((int) $viewer['role'] === 0) ? implode(' ', $state['lines']) : lang('Only an administrator can change the agents.'));
        }
    }

    return array('error' => '', 'field' => '', 'moved' => $moved, 'asked' => $asked);
}

/**
 * Writes the application's scopes over the ones just read, so a save of
 * Application Access in between is not lost; read once more when it was. What
 * hangs on a permission goes with it, as Application Access does it.
 *
 * @param array  $viewer
 * @param array  $app      ws_permission_window_subject()['app']
 * @param array  $moved    ws_permission_window_moved()
 * @param array  $groups   api_scope_groups()
 * @param string $username
 * @return bool
 */
function ws_permission_window_write($viewer, $app, $moved, $groups, $username)
{
    $id = (int) $app['id'];
    $before = pg_audit_fetch('api_apps', $id);
    $written = false;

    for ($try = 0; ($try < 2) && !$written; $try++) {
        $stored = db_value("SELECT scopes FROM api_apps WHERE id = '" . $id . "'");

        if ($stored === false) {
            return false;
        }

        // As they are stored: a scope that was not moved is not widened here.
        $held = json_decode((string) $stored, true);
        $held = is_array($held) ? array_values(array_map('strval', $held)) : array();
        $scopes = ws_permission_window_scopes($held, $moved, $groups);

        // A stop moved between "Proposes" and "Without asking" leaves the
        // scopes as they are.
        if (!array_diff($held, $scopes) && !array_diff($scopes, $held)) {
            return true;
        }

        $done = db("UPDATE api_apps SET scopes = '" . e(json_encode(api_scopes_for_kind($scopes, 'server'))) . "', updated_timestamp = UNIX_TIMESTAMP()
            WHERE id = '" . $id . "' AND COALESCE(scopes, '') = '" . e((string) $stored) . "'");
        $written = ($done !== false) && (mysqli_affected_rows(db::$con) > 0);
    }

    if (!$written) {
        return false;
    }

    // Every assistant on this application loses what stood on a write
    // permission it no longer holds; the stops of this window's own assistant
    // are written after it (ws_permission_window_leaves()).
    ws_standing_site_follow($viewer, $id, $stored);

    $lost = array_diff($held, $scopes);

    if (in_array('workspace:mail_send', $lost, true)) {
        require_once(PG_FUNCTIONS_DIR . '/includes/api/app_mail_send_view.php');
        $mail = db_item("SELECT mail_send_boxes, mail_send_daily FROM api_apps WHERE id = '" . $id . "'");

        if (is_array($mail) && ((string) $mail['mail_send_boxes'] !== '')) {
            api_app_mail_send_write($id, $app['name'], $mail, array('boxes' => '', 'daily' => 0), $username);
        }
    }

    if (in_array('storefront:checkout', $lost, true)) {
        pg_api_panel_require('return_hosts');
        api_return_hosts_write($id, $app['api_key'], $app['name'], api_return_hosts_of($id, $app['api_key']), array(), $username);
    }

    pg_audit_record('update', 'api_apps', $id, $before);
    log_activity(lang(array('string' => 'API application ({var:1}) was changed.', 'vars' => $app['name'])), $username);

    return true;
}

/**
 * Gives and takes back the standing permissions the moved stops say. A
 * permission moved to any other stop loses the one it has.
 *
 * @param array  $viewer
 * @param string $leave_key
 * @param array  $moved
 * @return bool false when one was refused
 */
function ws_permission_window_leaves($viewer, $leave_key, $moved)
{
    $was = array();
    $on = array();

    foreach (array_intersect_key(ws_permission_window_kinds(), $moved) as $key => $kind) {
        $alone = ($moved[$key] === 'alone');
        // Said as moved, so it is written whatever stands now.
        $was[$kind] = $alone ? '0' : '1';

        if ($alone) {
            $on[$kind] = '1';
        }
    }

    // Nothing is stored where the table is not there yet.
    return !$was || (!$on && !ws_standing_ready()) || ws_standing_site_card_save($viewer, array($leave_key => $was), array($leave_key => $on));
}

/**
 * Writes a window's save that ws_permission_window_check() let through.
 *
 * @param array    $viewer
 * @param array    $subject
 * @param array    $checked  ws_permission_window_check()
 * @param array    $groups
 * @param liveform $liveform
 * @param callable $warn     takes a refusal's sentence
 */
function ws_permission_window_save($viewer, $subject, $checked, $groups, $liveform, $warn)
{
    $username = (string) ($_SESSION['sessionusername'] ?? '');

    if (!$checked['moved'] && ($checked['asked'] === null)) {
        $liveform->add_notice(lang('Nothing changed.'));

        return;
    }

    if ($checked['moved']) {
        if (!ws_permission_window_write($viewer, $subject['app'], $checked['moved'], $groups, $username)) {
            $warn(lang('The permissions could not be saved. Please try again.'));

            return;
        }

        if (!ws_permission_window_leaves($viewer, $subject['leave_key'], $checked['moved'])) {
            $warn(lang('What an assistant may do without asking could not be saved.'));
        } else {
            $liveform->add_notice(lang(array('string' => 'The permissions of {var:1} were saved.', 'vars' => h($subject['name']))));
        }
    }

    if ($checked['asked'] === null) {
        return;
    }

    if ($subject['key'] === 'claude') {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/claude_key_reach.php');
        ws_claude_key_narrow_post($liveform, $username, $warn);
    } elseif ($checked['asked']) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/agents_settings.php');
        ws_agents_settings_act($viewer, 'agent_asked_on', (int) $subject['agent']['id'], $liveform, $warn);
    } else {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api_agent_asked.php');
        $error = ws_agent_asked_only_set($subject['agent'], false);

        if ($error !== '') {
            $warn($error);
        } else {
            $liveform->add_notice(lang(array('string' => 'The agent @{var:1} reaches everything its permissions allow again.', 'vars' => h($subject['agent']['handle']))));
        }
    }
}
