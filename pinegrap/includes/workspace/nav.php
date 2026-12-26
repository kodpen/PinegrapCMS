<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the way around it: one list of the channels, the discussions,
 * the groups and the workspace's own screens, in the Workspace panel of the
 * main menu on every panel page (assets/js/workspace_side.js draws it). This
 * file decides what the list holds and for whom, and builds its data: printed
 * with the page on the workspace's own screens, asked for with the ws_side
 * action (includes/workspace/actions.php) the first time the panel opens
 * anywhere else.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// The functions the panel's frame calls live in frame.php, loaded on every
// panel page without the rest of the module.
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/frame.php');

/**
 * The places of the workspace, in the groups the list shows them in, each
 * under the gate of the screen it opens.
 *
 * @param array      $viewer
 * @param array|null $flags  what the gates found, for a test (notes,
 *                           calendar_feed, actions, messages, flows, mcp, base);
 *                           null asks them
 * @return array[] head (the settings gear beside the search), top (Today,
 *                 the one place over the channels), tools (the tiles), more
 *                 (behind the More tile) => items (key, label, icon, url; a
 *                 tile's short name; count, a tile's number; menu_icon, the
 *                 main menu row the place stands for)
 */
function ws_nav_groups($viewer, $flags = null)
{
    if ($flags === null) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/calendar_feed.php');

        $flags = array(
            'notes'         => function_exists('ws_notes_ready') && ws_notes_ready(),
            // Every member keeps tables of their own (wtables.php); the
            // place that lists them is named Data.
            'wtables'       => function_exists('ws_wtables_ready') && ws_wtables_ready(),
            'calendar_feed' => ws_calendar_feed_ready(),
            // Staff's scheduled actions, until Flows lists them
            // (ws_flows_scheduled()); their scheduled messages stay here.
            'actions'       => function_exists('ws_can_schedule') && ws_can_schedule($viewer)
                && !(function_exists('ws_flows_scheduled') && ws_flows_scheduled($viewer)),
            'messages'      => function_exists('ws_can_schedule_messages') && ws_can_schedule_messages($viewer),
            // Staff draw flows, and whoever may run a channel's live flow
            // finds it here too (flows.php).
            'flows'         => function_exists('ws_flows_nav_visible') && ws_flows_nav_visible($viewer),
            // Each person's own accounts on the MCP servers and their tool
            // forms, while a server is on (mcp_form.php).
            'mcp'           => function_exists('ws_mcp_active_servers') && (bool) ws_mcp_active_servers(),
            // A booking staff member's own meeting link (booking_link_screen.php).
            'meeting_link'  => function_exists('pg_booking_link_screen_member') && isset($viewer['id'])
                && (pg_booking_link_screen_member((int) $viewer['id']) !== null),
            // The general memory the agent channels share, for whoever may
            // post in one of them (channel_memory.php).
            'memory'        => function_exists('ws_memory_general_can') && ws_memory_general_can($viewer),
        );
    }

    $base = isset($flags['base']) ? (string) $flags['base'] : OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/';

    // Today alone over the channels; the list draws the Notifications row
    // under it, which opens the bell, the one inbox. My Tasks leads the tiles.
    $groups = array(
        'head' => array(),
        'top' => array(
            array('key' => 'home', 'label' => lang('Today'), 'icon' => 'bi-house', 'url' => $base . 'workspace.php?view=home'),
        ),
        'tools' => array(
            array('key' => 'tasks', 'label' => lang('My Tasks'), 'short' => lang('Tasks'), 'icon' => 'bi-check2-square', 'url' => $base . 'workspace_tasks.php'),
        ),
        'more' => array(),
    );

    // The tiles: the screens of a working day, in the order they are drawn.
    // A tile shows a short name; the full one is its title.
    if (!empty($flags['notes'])) {
        $groups['tools'][] = array('key' => 'notes', 'label' => lang('My Notes'), 'short' => lang('Notes'), 'icon' => 'bi-journal-text', 'menu_icon' => 'notes', 'url' => $base . 'workspace_notes.php');
    }

    if (!empty($flags['wtables'])) {
        $groups['tools'][] = array('key' => 'wtables', 'label' => lang('Data'), 'icon' => 'bi-table', 'url' => $base . 'workspace_wtables.php');
    }

    if (!empty($flags['flows'])) {
        $groups['tools'][] = array('key' => 'flows', 'label' => lang('Automation flows'), 'short' => lang('Flows'), 'icon' => 'bi-diagram-3', 'menu_icon' => 'flows', 'url' => $base . 'workspace_flows.php');
    }

    $groups['tools'][] = array('key' => 'calendar', 'label' => lang('Work Calendar'), 'short' => lang('Calendar'), 'icon' => 'bi-calendar3', 'url' => $base . 'workspace_calendar.php');
    $groups['tools'][] = array('key' => 'my_calendar', 'label' => lang('My calendar'), 'icon' => 'bi-calendar-heart', 'url' => $base . 'workspace_my_calendar.php');
    $groups['tools'][] = array('key' => 'board', 'label' => lang('Planning Board'), 'short' => lang('Board'), 'icon' => 'bi-calendar-week', 'url' => $base . 'workspace_board.php');
    $groups['tools'][] = array('key' => 'timeline', 'label' => lang('Decision Timeline'), 'short' => lang('Decisions'), 'icon' => 'bi-clock-history', 'url' => $base . 'workspace_timeline.php');

    // E-mail is read in Communication › Incoming e-mail (messages_mail.php),
    // so the list has no tile for it.

    // Behind More: the screens visited now and then. Scheduled actions are
    // staff's (scheduled.php); everybody else finds their own scheduled
    // messages on the same screen.
    if (!empty($flags['actions'])) {
        $groups['more'][] = array('key' => 'scheduled', 'label' => lang('Scheduled actions'), 'icon' => 'bi-alarm', 'url' => $base . 'workspace.php?view=scheduled');
    } elseif (!empty($flags['messages'])) {
        $groups['more'][] = array('key' => 'scheduled', 'label' => lang('Scheduled messages'), 'icon' => 'bi-alarm', 'url' => $base . 'workspace.php?view=scheduled');
    }

    if (!empty($flags['mcp'])) {
        $groups['more'][] = array('key' => 'mcp', 'label' => lang('My MCP connections'), 'icon' => 'bi-plug', 'url' => $base . 'workspace_mcp.php');
    }

    if (!empty($flags['calendar_feed'])) {
        $groups['more'][] = array('key' => 'calendar_feed', 'label' => lang('Calendar subscription'), 'icon' => 'bi-calendar-plus', 'url' => $base . 'workspace_calendar_feed.php');
    }

    if (!empty($flags['meeting_link'])) {
        $groups['more'][] = array('key' => 'meeting_link', 'label' => lang('My meeting link'), 'icon' => 'bi-person-video3', 'url' => $base . 'workspace_meeting_link.php');
    }

    // Read outside a channel too, so a new agent channel finds what the
    // old ones kept; it opens as a drawer on the channel screen.
    if (!empty($flags['memory'])) {
        $groups['more'][] = array('key' => 'memory', 'label' => lang('General memory'), 'icon' => 'bi-journal-bookmark', 'url' => $base . 'workspace.php?view=home&panel=memory');
    }

    $groups['more'][] = array('key' => 'archived', 'label' => lang('Archived channels'), 'icon' => 'bi-archive', 'url' => $base . 'workspace.php?view=home&panel=archived');

    // The private channels' audit is staff's (ws_viewer(): role below 3).
    if ((int) $viewer['role'] < 3) {
        $groups['more'][] = array('key' => 'audit', 'label' => lang('Private channels'), 'icon' => 'bi-shield-lock', 'url' => $base . 'workspace.php?view=home&panel=audit');
    }

    if (!empty($viewer['settings'])) {
        $groups['head'][] = array('key' => 'settings', 'label' => lang('Workspace Settings'), 'icon' => 'bi-sliders', 'url' => $base . pg_settings_workspace_link());
    }

    return $groups;
}

/**
 * The titles of the groups.
 *
 * @return array
 */
function ws_nav_group_titles()
{
    return array(
        'tools' => lang('Tools'),
        'more'  => lang('More'),
    );
}

/**
 * The places as the list draws them: the groups in their order, each item
 * with only what the browser needs.
 *
 * @param array $groups ws_nav_groups()
 * @return array head, top, tools, more => [key, label, short, icon, url, count (when one),
 *               svg (the menu row's drawing, when the place stands for one)]
 */
function ws_side_nav($groups)
{
    $out = array();

    foreach (array('head', 'top', 'tools', 'more') as $group) {
        $out[$group] = array();

        foreach ((array) ($groups[$group] ?? array()) as $item) {
            $entry = array(
                'key'   => (string) $item['key'],
                'label' => (string) $item['label'],
                'short' => (string) ($item['short'] ?? $item['label']),
                'icon'  => (string) $item['icon'],
                'url'   => (string) $item['url'],
            );

            // A tile that stands for a main menu row (My Notes, Automation
            // flows) draws that row's icon; the bi icon is its fallback.
            $svg = (!empty($item['menu_icon']) && function_exists('pg_menu_icon_cite')) ? pg_menu_icon_cite($item['menu_icon']) : '';

            if ($svg !== '') {
                $entry['svg'] = $svg;
            }

            // A number on the tile, as the unread e-mails.
            if (!empty($item['count'])) {
                $entry['count'] = (int) $item['count'];
            }

            $out[$group][] = $entry;
        }
    }

    return $out;
}

/**
 * The keys of the words the list uses (assets/js/workspace_side.js), each
 * read from the screen's own set so a word is written in one place.
 *
 * @return string[]
 */
function ws_side_js_keys()
{
    return array(
        'pal_open', 'pal_shortcut', 'new_channel', 'pin', 'unpin', 'channels',
        'th_show_all', 'th_show_fewer', 'no_channels', 'dm_title', 'dm_new', 'dm_visitors', 'chat_pick', 'dm_door', 'side_in_call', 'side_chats',
        'side_expand', 'side_collapse', 'grp_expand', 'grp_collapse', 'grp_access', 'side_group_none', 'grp_new', 'side_channels_add',
        'more', 'loading', 'error_generic', 'join',
        'side_find', 'side_join', 'side_draft', 'side_unread', 'side_due', 'side_notices', 'side_row_new',
        'side_branch_hide', 'side_branch_show', 'side_branch_more', 'side_branch_less',
        'side_filter', 'side_all', 'side_unread_tab', 'side_keys', 'side_read_all', 'side_read_ask', 'side_read_yes', 'side_all_read',
        'talk_find', 'talk_none', 'talk_card_title', 'talk_card_text', 'talk_card_on', 'talk_card_close',
    );
}

/**
 * The words of the list, translated.
 *
 * @return array key => text
 */
function ws_side_js_strings()
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/palette.php');

    $all = array_merge(
        array(
            'dm_title'    => lang('Direct messages'),
            'dm_new'      => lang('New direct message'),
            'dm_visitors' => lang('Site visitors'),
            'chat_pick'   => lang('Select conversations'),
            'dm_door'     => lang('Direct messages are off. Turn on Chat'),
            // A direct message's row while its person is live in a call.
            'side_in_call' => lang('In a call'),
            // One section for the person's direct messages, their talks
            // with the assistants and AI Chat.
            'side_chats'  => lang('Chats'),
            // A group with no channel, one quiet line.
            'side_group_none' => lang('No channels yet'),
            // The Channels heading's "+" while it opens a menu.
            'side_channels_add' => lang('New channel or group'),
            'side_find'   => lang('Search or go to'),
            'side_join'   => ws_js_template('{var:1} channel{suffix:1} you could join', 1),
            'side_draft'  => lang('Unsent draft'),
            'side_unread' => lang('Unread messages'),
            'side_due'    => ws_js_template('{var:1} due today or before', 1),
            // The accessible name of a row's or a fold's count of the
            // reader's notifications.
            'side_notices'       => ws_js_template('{var:1} notification(s)', 1),
            // The Workspace row's count in the main menu, its hover sentence
            // (output.php writes the same one on the row it draws).
            'side_row_new'       => ws_js_template('{var:1} new item(s) for you', 1),
            // A channel's branch of followed discussions: its fold and the
            // row over the discussions behind the first ones.
            'side_branch_hide' => lang('Hide discussions'),
            'side_branch_show' => lang('Show discussions'),
            'side_branch_more' => ws_js_template('{var:1} more discussion{suffix:1}', 1),
            'side_branch_less' => lang('Show less'),
            // The All / Unread filter, Mark all as read and the keys.
            'side_filter'     => lang('Show'),
            'side_all'        => lang('All'),
            'side_unread_tab' => lang('Unread'),
            'side_keys'       => lang('Alt+Up and Alt+Down: the channel before or after; with Shift: the next unread one'),
            'side_read_all'   => lang('Mark all as read'),
            'side_read_ask'   => ws_js_template('Mark {var:1} conversation{suffix:1} as read?', 1),
            'side_read_yes'   => lang('Mark as read'),
            'side_all_read'   => lang('Everything is read'),
            // The talks-only list (the Workspace off): its search field
            // and the card at its foot.
            'talk_find'       => lang('Search a person or a conversation'),
            'talk_none'       => lang('Nobody found.'),
            'talk_card_title' => lang('Workspace'),
            'talk_card_text'  => lang('Turn on the Workspace to reach more: channels, tasks, notes, flows.'),
            'talk_card_on'    => lang('Turn on the Workspace'),
            'talk_card_close' => lang('Close'),
        ),
        ws_js_strings(),
        ws_threads_js_strings(),
        ws_groups_js_strings(),
        ws_palette_js_strings()
    );

    $out = array();

    foreach (ws_side_js_keys() as $key) {
        if (isset($all[$key])) {
            $out[$key] = (string) $all[$key];
        }
    }

    return $out;
}

/**
 * Everything the list draws, for one person: their channels, discussions and
 * groups as the channel screen gets them (ws_bootstrap), the places their
 * rights open and the words.
 *
 * Only the access functions choose what is in it - ws_channels_for() (public
 * channels and the private ones the person is in), ws_groups_for() (for
 * anybody but staff only the groups holding such a channel),
 * ws_threads_for() (the person's own discussions in channels they still
 * read) and ws_nav_groups() - so the browser draws what it gets and hides
 * nothing itself.
 *
 * @param array  $viewer ws_viewer()
 * @param string $screen ws_side_screen() of the page, '' elsewhere
 * @return array empty for anybody the workspace does not let in
 */
function ws_side_payload($viewer, $screen)
{
    if (empty($viewer['member'])) {
        return array();
    }

    // The Workspace off, direct messages on: talks only, and the card.
    if (!ws_enabled()) {
        return ws_side_talks_payload($viewer, $screen);
    }

    // A notification is counted on the row or the tools dock's cell it
    // belongs to; 'notices' is their sum (notice_places.php). A channel's
    // unread count stops at WS_SIDE_UNREAD_CAP: the list shows "99+" past 99.
    $nav = ws_side_nav(ws_nav_groups($viewer));
    $places = ws_notice_apply($viewer, ws_channels_for($viewer, false, WS_SIDE_UNREAD_CAP), ws_threads_for($viewer), $nav['tools']);
    $nav['tools'] = $places['tools'];

    return array(
        'v'        => 1,
        'screen'   => (string) $screen,
        'urls'     => array('workspace' => OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/workspace.php'),
        // What names the composer's draft slot (draftKey() in
        // workspace_side.js), as the channel screen's config gives it: the
        // site's api.php and the reader.
        'draft'    => array('site' => OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/api.php', 'me' => (int) $viewer['id']),
        // The reader's open tasks due today or before, on My Tasks (the
        // number Today's "Today and overdue" card counts).
        'tasks_due' => ws_tasks_due_counts((int) $viewer['id'], ws_task_reader_today())['due'],
        'nav'      => $nav,
        'titles'   => ws_nav_group_titles(),
        'notices'  => $places['sum'],
        'channels' => $places['channels'],
        'groups'   => ws_groups_for($viewer),
        'threads'  => $places['threads'],
        // The person's direct messages (direct.php), newest line first;
        // empty while they are off.
        'directs'  => ws_direct_on() ? ws_direct_side(ws_directs_for($viewer)) : null,
        // The person's talks with the assistants, the group "Assistants"
        // below them (assistant_talk_side.php); null with none to ask.
        'assistants' => ws_talk_side_for($viewer),
        // While they are off, the way to the Chat switch for a person who
        // may turn it on ('' for anybody else, and while they are on).
        'direct_door' => ws_direct_ready() ? ws_direct_door(true, ws_direct_on(), ws_direct_switch_url(validate_user())) : '',
        'chat'     => ws_side_chat(),
        'strings'  => ws_side_js_strings(),
    );
}

/**
 * The list with the Workspace off while direct messages are on (the main
 * menu's "Chat" row): the person's direct messages, "Site visitors" and the
 * card that the Workspace gives more; no place, channel, discussion, group
 * or tool of the Workspace. Empty while direct messages are off.
 *
 * @param array  $viewer ws_viewer()
 * @param string $screen ws_side_screen() of the page, '' elsewhere
 * @return array
 */
function ws_side_talks_payload($viewer, $screen)
{
    if (!ws_direct_on()) {
        return array();
    }

    return array(
        'v'        => 1,
        'talks'    => true,
        'screen'   => (string) $screen,
        'urls'     => array('workspace' => OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/workspace.php'),
        'draft'    => array('site' => OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/api.php', 'me' => (int) $viewer['id']),
        'tasks_due' => 0,
        'nav'      => array('head' => array(), 'top' => array(), 'tools' => array(), 'more' => array()),
        'titles'   => ws_nav_group_titles(),
        'notices'  => 0,
        'channels' => array(),
        'groups'   => array(),
        'threads'  => array(),
        'directs'  => ws_direct_side(ws_directs_for($viewer)),
        'chat'     => ws_side_chat(),
        'card'     => ws_talks_card(validate_user()),
        'strings'  => ws_side_js_strings(),
    );
}

/**
 * The list's section "Site visitors", while the chat is on: its unread
 * count and what the chat's own script (chat_backend.src.js) needs to draw
 * the person's chat conversations into it, each a link to its talk in the
 * frame (workspace.php?chat=N); null otherwise.
 *
 * @return array|null url, unread, script, config
 */
function ws_side_chat()
{
    if (!function_exists('pg_chat_enabled')) {
        require_once(PG_FUNCTIONS_DIR . '/chat.php');
    }

    if (!pg_chat_enabled()) {
        return null;
    }

    return array(
        'url'    => OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/workspace.php?chat=',
        'unread' => (int) pg_chat_unread_total(),
        'script' => pg_chat_script_url(),
        'config' => pg_chat_page_config(),
    );
}

/**
 * The list's data in the page, for the script to draw at once.
 *
 * @param array $payload ws_side_payload()
 * @return string '' for an empty payload or one that cannot be written
 */
function ws_side_inline($payload)
{
    if (empty($payload)) {
        return '';
    }

    $json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);

    if (!is_string($json) || ($json === '')) {
        return '';
    }

    return '<script type="application/json" id="ws-side-data">' . $json . '</script>';
}
