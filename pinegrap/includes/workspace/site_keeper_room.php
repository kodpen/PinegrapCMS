<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - what the area "Workspace" means for the Site keeper: it reads
 * no channel, so its new tasks and notes stand in the channel it reports to,
 * where people find them, and a new event on a calendar that visitors see
 * waits for a person whatever its duty may do by itself.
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
 * The channel a new task or note is made in when it is the Site keeper's: a
 * note of its own nobody could open, and a task of no channel few people
 * would. 0 for everybody else. Pure.
 *
 * @param array $viewer who writes it (ws_site_keeper_viewer() for the keeper)
 * @return int
 */
function ws_keeper_room($viewer)
{
    return pg_user_id_is_keeper($viewer['id'] ?? 0) ? max(0, (int) ($viewer['report_channel'] ?? 0)) : 0;
}

/**
 * What the area holds, as the step "Permission" and the running screen say
 * it, a line each. Pure but for lang().
 *
 * @param array $duty ws_keeper_duty()
 * @return string[] none for a duty that changes nothing there
 */
function ws_keeper_room_said($duty)
{
    if (!in_array((string) ($duty['areas']['workspace'] ?? 'off'), array('propose', 'apply'), true)) {
        return array();
    }

    return array(
        lang('New tasks and notes in the channel I report to, new calendar events and changes to them. I read no channel.'),
        lang('A new event on a calendar that visitors see always waits for you.'),
    );
}

/**
 * Which calendars a change shows something new on: those of a new event, and
 * of an event it publishes; none for any other change.
 *
 * @param array $change ws_ai_changes row
 * @return int[]
 */
function ws_keeper_event_calendars($change)
{
    if ((string) ($change['record_type'] ?? '') !== 'calendar_event') {
        return array();
    }

    $values = array_column((array) json_decode((string) ($change['fields'] ?? ''), true), 'to', 'name');

    if ((string) $change['action'] === 'create') {
        return array_values(array_filter(array_map('intval', (array) ($values['calendar_ids'] ?? array()))));
    }

    if (((string) $change['action'] !== 'update') || in_array($values['published'] ?? false, array(false, 0, '0', '', 'false'), true)) {
        return array();
    }

    return array_map('intval', (array) db_values("SELECT calendar_id FROM calendar_events_calendars_xref WHERE calendar_event_id = '" . (int) $change['record_id'] . "'"));
}

/**
 * Does a page that visitors open show one of these calendars? A page only
 * its own people open (a private folder) is not one. Pure.
 *
 * @param array[] $views     pg_calendar_view_pages(): page_folder, calendars (null for every one)
 * @param int[]   $calendars
 * @param array   $access    folder id => its access type
 * @return bool
 */
function ws_keeper_calendars_seen($views, $calendars, $access)
{
    foreach ((array) $views as $view) {
        if ((($view['calendars'] === null) || array_intersect($view['calendars'], (array) $calendars)) && !in_array($access[(int) $view['page_folder']] ?? 'private', array('private', ''), true)) {
            return true;
        }
    }

    return false;
}

/**
 * Must a change wait as visitors would meet its event on their calendar?
 *
 * @param array $change ws_ai_changes row
 * @return string '' | calendar (ws_keeper_why_said())
 */
function ws_keeper_event_held($change)
{
    $calendars = ws_keeper_event_calendars($change);

    if (!$calendars) {
        return '';
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/calendar_pages.php');
    $views = pg_calendar_view_pages();
    $access = array();

    foreach ($views as $view) {
        $access[(int) $view['page_folder']] = (string) get_access_control_type((int) $view['page_folder']);
    }

    return ws_keeper_calendars_seen($views, $calendars, $access) ? 'calendar' : '';
}
