<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the changes an assistant may make for the whole site without
 * asking (standing_leave.php): a product's "on sale" and an offer's status.
 * They are the stop "Without asking" of its permission window
 * (assistants_permission_window.php), which reads and writes them here.
 * Roles 0 to 2 see and change them. One that does not hold now is told as
 * given, with its reason; one the reader may not make cannot be given.
 * Every writer of an application's permissions calls ws_standing_site_follow().
 * Every writer of the application an assistant works through reads
 * ws_standing_site_apps() before and calls ws_standing_site_moved() after.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/standing_leave.php');

/**
 * What stands for each assistant, null for whoever may not change it.
 *
 * @param array $viewer
 * @return array|null assistants (key, name, handle, switches: kind => label,
 *                    on, rests, may, line)
 */
function ws_standing_site_card_values($viewer)
{
    if (!ws_standing_site_may($viewer) || !ws_standing_ready()) {
        return null;
    }

    $rows = ws_standing_site_rows();
    $may = array();

    foreach (array_keys(ws_change_standing_kinds()) as $kind) {
        $may[$kind] = ws_change_allowed($viewer, $kind);
    }

    $out = array();
    // One call looks at a giver and a kind once.
    $holds = array();

    foreach (ws_assistants() as $key => $assistant) {
        if (!ws_standing_key_is($key)) {
            continue;
        }

        $switches = array();

        foreach ($may as $kind => $allowed) {
            $leave = $rows[$key][$kind] ?? null;
            $by = is_array($leave) ? (int) $leave['given_by'] . ' ' . $kind : '';

            if (($by !== '') && !isset($holds[$by])) {
                $holds[$by] = array(ws_standing_holds($leave, $kind), ws_standing_person_name((int) $leave['given_by']));
            }

            // One whose giver may no longer give it is drawn as given: it would
            // hold again with their right, and is taken back by its switch.
            $on = ($by !== '');
            $rests = $on && !$holds[$by][0];
            $line = '';

            if ($rests) {
                $line = lang(array('string' => 'Not in force now: {var:1} allowed it and may not make this change any more. Switch it off to take it back.', 'vars' => $holds[$by][1]));
            } elseif ($on) {
                $line = lang(array('string' => 'Allowed by {var:1} on {var:2}', 'vars' => array($holds[$by][1], ws_standing_day((int) $leave['given_at']))));
            } elseif (!$allowed) {
                $line = lang('You may not make this change yourself.');
            }

            $switches[$kind] = array(
                'label' => ws_standing_kind_label($kind),
                'on'    => $on,
                'rests' => $rests,
                // Switched off by any of them; switched on by who may make it.
                'may'   => $on || $allowed,
                'line'  => $line,
            );
        }

        $out[] = array('key' => (string) $key, 'name' => (string) $assistant['name'], 'switches' => $switches);
    }

    return array('assistants' => $out);
}

/**
 * Writes the ones that were moved: one posted as it was drawn
 * changes nothing, so a permission given or taken back meanwhile stays.
 * Each is checked anew for the person saving.
 *
 * @param array $viewer
 * @param mixed $was    ws_standing_was, as drawn: assistant => kind => 0|1
 * @param mixed $posted ws_standing: assistant => kind => 1
 * @return bool false when one was refused
 */
function ws_standing_site_card_save($viewer, $was, $posted)
{
    if (!is_array($was) || !$was) {
        return true;
    }

    if (!ws_standing_site_may($viewer) || !ws_standing_ready()) {
        return false;
    }

    $rows = ws_standing_site_rows();
    $assistants = ws_assistants();
    $posted = is_array($posted) ? $posted : array();
    $kept = true;

    foreach ($was as $key => $kinds) {
        foreach (is_array($kinds) ? $kinds : array() as $kind => $drawn) {
            $on = is_array($posted[$key] ?? null) && !empty($posted[$key][$kind]);

            if ($on === (is_scalar($drawn) && ((string) $drawn === '1')) || !isset(ws_change_standing_kinds()[(string) $kind])) {
                continue;
            }

            $leave = $rows[(string) $key][(string) $kind] ?? null;

            if (!$on) {
                $kept = (!$leave || ws_standing_take_back($viewer, (int) $leave['id'])) && $kept;
            } elseif (!isset($assistants[(string) $key]) || !ws_change_allowed($viewer, (string) $kind)) {
                $kept = false;
            } elseif (!$leave || !ws_standing_holds($leave, (string) $kind)) {
                $kept = ws_standing_give($viewer, 0, 0, (string) $key, (string) $kind) && $kept;
            }
        }
    }

    return $kept;
}

/**
 * The application whose write permission an assistant's standing permission
 * rests on: a connected server's name answers through Pinegrap AI's, one
 * that is an agent itself through none.
 *
 * @param string $key ws_standing_leaves.assistant
 * @return int api_apps.id, 0 for none
 */
function ws_standing_site_app($key)
{
    if ($key === 'claude') {
        return (int) ws_claude_config(true)['app_id'];
    }

    if (preg_match('/^(agent|model):([1-9][0-9]{0,9})\z/', (string) $key, $match) === 1) {
        return (int) db_value("SELECT app_id FROM ws_agents WHERE id = '" . (int) $match[2] . "'");
    }

    if (strpos((string) $key, 'mcp:') === 0 && ws_mcp_agent_on(ws_mcp_server((int) substr($key, 4)))) {
        return 0;
    }

    return (int) ws_ai_config(true)['app_id'];
}

/**
 * Takes the site's standing permissions back whose write permission an
 * application did not hold both before and after its permissions were
 * written, or that is deleted. What stands now is read here, so it is called
 * once the write is done; a person's and a channel's own rows stay.
 *
 * @param array $viewer id and role of the person who wrote them
 * @param int   $app_id
 * @param mixed $before api_apps.scopes as it was stored before the write
 * @return bool false when one was refused
 */
function ws_standing_site_follow($viewer, $app_id, $before)
{
    $rows = ws_standing_site_rows();

    if (!$rows || ((int) $app_id <= 0)) {
        return true;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
    pg_api_panel_require('scopes');

    $after = db_value("SELECT scopes FROM api_apps WHERE id = '" . (int) $app_id . "'");
    $held = array_intersect(ws_claude_scopes_of($before), ws_claude_scopes_of($after));
    $groups = api_scope_groups();
    $was = array();

    foreach ($rows as $key => $kinds) {
        if (ws_standing_site_app((string) $key) !== (int) $app_id) {
            continue;
        }

        foreach (array_keys($kinds) as $kind) {
            // The kinds "product" and "offer" are the groups "products" and "offers".
            if (!in_array($groups[$kind . 's']['write'] ?? '', $held, true)) {
                $was[$key][$kind] = '1';
            }
        }
    }

    return ws_standing_site_card_save($viewer, $was, null);
}

/**
 * The application and the name of each assistant the site allows something
 * without asking, as they stand before a write of the choice of application.
 *
 * @return array assistant => app_id, name
 */
function ws_standing_site_apps()
{
    $out = array();

    foreach (array_keys(ws_standing_site_rows()) as $key) {
        $name = ws_standing_assistant_name((string) $key);
        $out[$key] = array('app_id' => ws_standing_site_app((string) $key), 'name' => ($name !== (string) $key) ? $name : ws_standing_site_name_off((string) $key));
    }

    return $out;
}

/**
 * The name of an assistant that is not among ws_assistants() now, as one
 * switched off is.
 *
 * @param string $key ws_standing_leaves.assistant
 * @return string the key itself where nothing names it
 */
function ws_standing_site_name_off($key)
{
    if (($key === 'ai') || ($key === 'claude')) {
        return ($key === 'ai') ? 'Pinegrap AI' : 'Claude';
    }

    $id = (int) substr($key, (int) strpos($key, ':') + 1);

    if (strpos($key, 'mcp:') === 0) {
        $server = ws_mcp_server($id);

        return $server ? '@' . $server['alias'] : $key;
    }

    return (string) (ws_agent($id)['name'] ?? $key);
}

/**
 * Takes the site's standing permissions back of the assistants that work
 * through another application than before, whatever that one may do. What is
 * stored now is read here, so it is called once the write is done; a
 * person's and a channel's own rows stay.
 *
 * @param array $viewer id and role of the person who chose the application
 * @param array $before ws_standing_site_apps(), read before the write
 * @return string what the save says about it (HTML), '' when none was taken back
 */
function ws_standing_site_moved($viewer, $before)
{
    $rows = $before ? ws_standing_site_rows() : array();
    $was = array();
    $names = array();

    foreach (array_intersect_key($before, $rows) as $key => $assistant) {
        if (ws_standing_site_app((string) $key) !== $assistant['app_id']) {
            $was[$key] = array_fill_keys(array_keys($rows[$key]), '1');
            $names[] = $assistant['name'];
        }
    }

    if (!$was) {
        return '';
    }

    if (!ws_standing_site_card_save($viewer, $was, null)) {
        return lang('What an assistant may do without asking could not be saved.');
    }

    return lang(array('string' => 'The application changed, so what was allowed without asking was taken back: {var:1}.', 'vars' => h(implode(', ', $names))));
}
