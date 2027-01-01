<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - what the panel's frame calls on every page.
 *
 * The header (output_header(): the quick note beside the bell, the person's
 * status in the account menu) and the main menu (output_menu(): the
 * Workspace row, its unread count, the empty shell of its list, the pinned
 * My Notes and Incoming e-mail rows), the Settings button's two gates
 * (pg_settings_workspace_settings_allowed(),
 * pg_settings_mail_settings_allowed()) and the Communication row's mail check
 * (pg_messages_mail_visible()) and unread count (pg_messages_mail_unread(),
 * also read by the dashboard's Incoming e-mail card for its gate) need a
 * handful of the module's functions. They live here, with the access file
 * they ask, so a panel page that is not the Workspace's loads these two files
 * and not the whole module (bootstrap.php, about 250 files). Every file that
 * held one of them loads this file, and bootstrap.php loads it too, so a
 * caller that loads either finds them all.
 *
 * Only the functions the frame calls, and what those call (a function_exists()
 * guard counts: ws_can_read_channel() asks for ws_thread_parent_channel()),
 * belong here; the list's data (ws_side_payload()) is asked for on the
 * Workspace's own screens, which have loaded the module themselves.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/access.php');

/**
 * The longest note, in characters (the quick note's limit, and notes.php's).
 */
define('WS_NOTE_MAX', 60000);

// ── From notify.php ──────────────────────────────────────────────────

/**
 * How many things wait for a person, for the menu badge.
 *
 * @param int $user_id
 * @return int
 */
function ws_inbox_unread_count($user_id)
{
    static $cache = array();

    $user_id = (int) $user_id;

    if (!isset($cache[$user_id])) {
        $cache[$user_id] = ws_ready()
            ? (int) db_value("SELECT COUNT(*) FROM ws_inbox WHERE user_id = '" . $user_id . "' AND read_at = 0")
            : 0;
    }

    return $cache[$user_id];
}

// ── From nav.php ─────────────────────────────────────────────────────

/**
 * Which place of the workspace a screen is, by its file: the list marks it,
 * carries its data in the page and opens by itself there.
 *
 * @param string $script the screen's path or file name ($_SERVER['SCRIPT_NAME'])
 * @return string the key of ws_nav_groups(), 'channels' for the channel
 *                screen, '' for any other file
 */
function ws_side_screen($script)
{
    $screens = array(
        'workspace.php'               => 'channels',
        'workspace_tasks.php'         => 'tasks',
        'workspace_notes.php'         => 'notes',
        'workspace_wtables.php'       => 'wtables',
        'workspace_board.php'         => 'board',
        'workspace_calendar.php'      => 'calendar',
        'workspace_my_calendar.php'   => 'my_calendar',
        'workspace_calendar_feed.php' => 'calendar_feed',
        'workspace_meeting_link.php'  => 'meeting_link',
        'workspace_timeline.php'      => 'timeline',
        'workspace_flows.php'         => 'flows',
        'workspace_mcp.php'           => 'mcp',
        'workspace_settings.php'      => 'settings',
        'settings_workspace_team.php'       => 'settings',
        'settings_workspace_assistants.php' => 'settings',
        'settings_workspace_channels.php'   => 'settings',
        // Opened from its row there (site_keeper_card.php).
        'site_keeper.php'             => 'settings',
        // A template is written from the settings (templates.php).
        'workspace_template.php'      => 'settings',
    );

    $file = basename(str_replace('\\', '/', (string) $script));

    return $screens[$file] ?? '';
}

/**
 * The list's place in the Workspace panel of the main menu: an empty box
 * with grey rows standing for the list, which the script fills.
 *
 * @param array $args api (the panel's api.php), target ('_parent' in the
 *                    page toolbar's frame), auto (open the panel by itself),
 *                    loading, error, retry (the words shown before the words
 *                    of the list have arrived)
 * @return string
 */
function ws_side_markup($args)
{
    $attributes = ' data-ws-side-api="' . h((string) ($args['api'] ?? '')) . '"'
        . ' data-ws-side-loading="' . h((string) ($args['loading'] ?? '')) . '"'
        . ' data-ws-side-error="' . h((string) ($args['error'] ?? '')) . '"'
        . ' data-ws-side-retry="' . h((string) ($args['retry'] ?? '')) . '"';

    if (($args['target'] ?? '') !== '') {
        $attributes .= ' data-ws-side-target="' . h((string) $args['target']) . '"';
    }

    if (!empty($args['auto'])) {
        $attributes .= ' data-pg-menu-auto';
    }

    $rows = str_repeat('<div class="ws-skeleton-row" aria-hidden="true"><span class="ws-skeleton-dot"></span><span class="ws-skeleton-bar"></span></div>', 6);

    return '<div id="ws-menu-side" class="ws-menu-side" data-ws-side' . $attributes . '>'
        . '<div class="ws-skeleton ws-side-loading" role="status" aria-busy="true"><span class="visually-hidden">' . h((string) ($args['loading'] ?? '')) . '</span>' . $rows . '</div>'
        . '</div>';
}

// ── From notes.php ───────────────────────────────────────────────────

/**
 * Are notes installed (4.110)?
 *
 * @return bool
 */
function ws_notes_ready()
{
    static $ready = null;

    if ($ready === null) {
        $ready = pg_schema_has('ws_notes') && pg_schema_has('ws_note_shares')
            && pg_schema_has('ws_notes', 'updated_by');
    }

    return $ready;
}

/**
 * Can a person pin My Notes to the panel menu (2026.4.8, 8.112)?
 *
 * @return bool
 */
function ws_notes_menu_ready()
{
    static $ready = null;

    if ($ready === null) {
        $ready = ws_notes_ready() && pg_schema_has('ws_profiles', 'notes_pinned');
    }

    return $ready;
}

/**
 * Has the person pinned My Notes to the panel menu? The menu then draws it as
 * a row of its own right under the workspace (includes/fn/output.php).
 *
 * @param int $user_id
 * @return bool
 */
function ws_notes_menu_pinned($user_id)
{
    if (((int) $user_id <= 0) || !ws_notes_menu_ready()) {
        return false;
    }

    return ((int) db_value("SELECT notes_pinned FROM ws_profiles WHERE user_id = '" . (int) $user_id . "'") === 1);
}

/**
 * The quick note in the panel's header: a button beside the bell that opens a
 * box, and what is written there becomes one of the person's notes through
 * the same save the notes screen uses (ws_note_save, the ws_note_save action).
 * The box also leads to My Notes. Drawn by output_header() for the members of
 * the team while the workspace is on; the script is backend.src.js's.
 *
 * @param array  $rights        ws_rights() of the person
 * @param string $parent_target the target attribute the header's links carry
 * @return string '' when the person keeps no notes here
 */
function ws_notes_quick_markup($rights, $parent_target = '')
{
    if (empty($rights['member']) || !ws_notes_ready()) {
        return '';
    }

    $base = OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/';

    // The button and the box's links stand for the My Notes row, so they
    // draw its icon (pg_menu_icon_cite()).
    $notes_icon = function_exists('pg_menu_icon_cite') ? pg_menu_icon_cite('notes') : '';
    $notes_icon_me = function_exists('pg_menu_icon_cite') ? pg_menu_icon_cite('notes', 'me-1') : '';

    if ($notes_icon === '') {
        $notes_icon = '<span class="bi bi-journal-plus" aria-hidden="true"></span>';
        $notes_icon_me = '<i class="bi bi-journal-text me-1" aria-hidden="true"></i>';
    }

    return '
                <ul class="navbar-nav pg-quick-note-nav">
                    <li class="nav-item pg-menu-wrap no-arrow no-popover" title="' . h(lang('Quick note')) . '">
                        <button type="button" id="pg_quick_note_toggle" class="nav-link nav-link-sm no-popover pg-menu-caret" data-bs-toggle="menu" data-bs-auto-close="outside" aria-expanded="false" aria-label="' . h(lang('Quick note')) . '">
                            ' . $notes_icon . '
                        </button>
                        <div id="pg_quick_note" class="menu shadow p-5 bg-body backdrop mt-nav-link-sm border-dropdown-menu position-fixed end-0 top-0" aria-labelledby="pg_quick_note_toggle">
                            <form data-pg-quick-note class="disable_shortcut" novalidate
                                data-api="' . h($base . 'api.php') . '"
                                data-note-url="' . h($base . 'workspace_notes.php?note=') . '"
                                data-saved="' . h(lang('Saved to your notes.')) . '"
                                data-open="' . h(lang('Open the note')) . '"
                                data-failed="' . h(lang('The note could not be saved.')) . '">
                                <div class="d-flex align-items-center justify-content-between gap-3 mb-3">
                                    <label for="pg_quick_note_text" class="fw-semibold small mb-0">' . $notes_icon_me . h(lang('Quick note')) . '</label>
                                    <a class="small pg-link-body-emphasis" href="' . h($base . 'workspace_notes.php') . '"' . $parent_target . '>' . $notes_icon_me . h(lang('My Notes')) . '</a>
                                </div>
                                <textarea id="pg_quick_note_text" name="body" class="pg-input pg-input-sm" rows="4" maxlength="' . WS_NOTE_MAX . '" placeholder="' . h(lang('Write a note. Its first line becomes its title.')) . '"></textarea>
                                <div class="d-flex align-items-center flex-wrap gap-3 mt-3">
                                    <button type="submit" class="btn btn-sm btn-solid theme-primary rounded-pill px-5">' . h(lang('Save')) . '</button>
                                    <span class="small fg-secondary d-none sm:d-inline">Ctrl+Enter</span>
                                    <span class="small ms-auto" data-pg-quick-note-status role="status"></span>
                                </div>
                            </form>
                        </div>
                    </li>
                </ul>';
}

// ── From people.php ──────────────────────────────────────────────────

/**
 * Whether the site has the status column (step 11.0.290); before it no
 * status is read, drawn or told.
 *
 * @return bool
 */
function ws_person_status_ready()
{
    return function_exists('pg_person_status_decode') && pg_schema_has('ws_profiles', 'status');
}

/**
 * A person's time zone by its stored name: their own, else the site's
 * (pg_timezone_person(): any name PHP knows, Etc/Greenwich included).
 *
 * @param string $name user.timezone
 * @return string
 */
function ws_person_status_zone_name($name)
{
    return pg_timezone_person($name, (string) date_default_timezone_get());
}

/**
 * The status on a person's brief: null with none, an ended one, or before
 * the column exists.
 *
 * @param array $row a ws_people_select() row
 * @return array|null pg_person_status_present()
 */
function ws_person_status_brief($row)
{
    if (!isset($row['status']) || ((string) $row['status'] === '') || !function_exists('pg_person_status_decode')) {
        return null;
    }

    $now = time();

    return pg_person_status_present(pg_person_status_decode($row['status'], $now), $now, ws_person_status_zone_name($row['timezone'] ?? ''));
}

/**
 * A person's own status as the screens and the API give it: null with none
 * set, an ended one, or before the column exists.
 *
 * @param int $user_id
 * @return array|null pg_person_status_present()
 */
function ws_person_status_get($user_id)
{
    $user_id = (int) $user_id;

    if (($user_id <= 0) || !ws_person_status_ready()) {
        return null;
    }

    $row = db_item("SELECT p.status AS status, u.timezone AS timezone
        FROM user u
        LEFT JOIN ws_profiles p ON p.user_id = u.user_id
        WHERE u.user_id = '" . $user_id . "'");

    return is_array($row) ? ws_person_status_brief($row) : null;
}

// ── From person_status_screen.php ────────────────────────────────────

/**
 * The icon and tone of each kind, in the order the kinds are offered. Pure.
 *
 * @return array kind => array(icon, tone)
 */
function ws_person_status_looks()
{
    return array(
        'available' => array('bi-check-circle', 'teal'),
        'busy'      => array('bi-dash-circle', 'rose'),
        'meeting'   => array('bi-people', 'blue'),
        'out'       => array('bi-door-open', 'amber'),
        'sleeping'  => array('bi-moon', 'violet'),
        'leave'     => array('bi-airplane', 'gray'),
    );
}

/**
 * The account menu's row of the status, above My Account: "Set a status",
 * or the status itself (icon, label, its end) once one is set. It is a link
 * to the channel screen, which opens the dialog (?panel=status); on a screen
 * that runs workspace.js the dialog opens in place. '' for anyone who is not
 * a team member, with the Workspace off, or before the column exists.
 *
 * @param array  $workspace ws_rights() of the signed-in user, or null
 * @param int    $user_id
 * @param string $software_url
 * @param string $extra      the row's attributes beyond the address
 * @return string
 */
function ws_person_status_menu_row($workspace, $user_id, $software_url, $extra = '')
{
    if (empty($workspace['member']) || !function_exists('ws_person_status_ready') || !function_exists('ws_enabled') || !ws_enabled() || !ws_person_status_ready()) {
        return '';
    }

    return ws_person_status_menu_markup(ws_person_status_get((int) $user_id), $software_url . '/workspace.php?panel=status', $extra);
}

/**
 * The markup of the account menu's status row. Pure.
 *
 * @param array|null $status pg_person_status_present()
 * @param string     $href
 * @param string     $extra
 * @return string
 */
function ws_person_status_menu_markup($status, $href, $extra = '')
{
    $looks = ws_person_status_looks();

    if (is_array($status) && isset($looks[$status['kind'] ?? ''])) {
        $look = $looks[$status['kind']];
        $words = trim((string) $status['label'] . ' ' . (string) ($status['until_words'] ?? ''));
        $icon = '<i class="bi ' . $look[0] . ' ws-person-status-ink pg-tone-' . $look[1] . '" aria-hidden="true"></i>';
        $text = h($words);
    } else {
        $icon = '<i class="bi bi-emoji-smile" aria-hidden="true"></i>';
        $text = h(lang('Set a status'));
    }

    return '
                            <li><a class="menu-item" href="' . h($href) . '" data-pg-person-status' . $extra . '>' . $icon . '<span class="pg-um-text">' . $text . '</span></a></li>';
}

// ── From mail_menu.php ───────────────────────────────────────────────

/**
 * Has the database the column of the pin (2026.11.0, 11.0.239)?
 *
 * @return bool
 */
function ws_mail_menu_ready()
{
    return pg_schema_has('ws_profiles', 'mail_pinned');
}

/**
 * Has the person pinned Incoming e-mail to their main menu?
 *
 * @param int $user_id
 * @return bool
 */
function ws_mail_menu_pinned($user_id)
{
    if (((int) $user_id <= 0) || !ws_mail_menu_ready()) {
        return false;
    }

    return ((int) db_value("SELECT mail_pinned FROM ws_profiles WHERE user_id = '" . (int) $user_id . "'") === 1);
}

// ── From mail_list.php ──────────────────────────────────────────────────

/**
 * Whether the E-mails place is in the reader's list: a box writes into a
 * channel, one of its routes' included, that they may read, or a channel
 * they may read holds conversations of a box since removed or moved, which
 * stay where they are and open nowhere else when the channel is a mailbox's
 * own room.
 *
 * @param array $viewer
 * @return bool
 */
function ws_mail_list_visible($viewer)
{
    if (!ws_mail_ready() || empty($viewer['member'])) {
        return false;
    }

    $asked = array();

    foreach ((array) db_items("SELECT id, channel_id, settings FROM ws_mail_boxes ORDER BY id LIMIT 50") as $box) {
        $channel_ids = array((int) $box['channel_id']);

        foreach (ws_mail_routes($box) as $route) {
            $channel_ids[] = (int) $route['channel_id'];
        }

        foreach (array_unique($channel_ids) as $channel_id) {
            $channel = ($channel_id > 0) ? ws_channel($channel_id) : null;
            $asked[$channel_id] = true;

            if ($channel && ws_can_read_channel($viewer, $channel)) {
                return true;
            }
        }
    }

    foreach ((array) db_values("SELECT DISTINCT channel_id FROM ws_mail_conversations") as $channel_id) {
        $channel = (((int) $channel_id > 0) && !isset($asked[(int) $channel_id])) ? ws_channel((int) $channel_id) : null;

        if ($channel && ws_can_read_channel($viewer, $channel)) {
            return true;
        }
    }

    return false;
}

/**
 * When a conversation's last message came or left, its place in the lists;
 * one where nothing did yet (its only mail could not leave) stands where it
 * was written. Pure.
 *
 * @param array $conversation ws_mail_conversations row
 * @return int
 */
function ws_mail_last_at($conversation)
{
    $last = max((int) ($conversation['last_in_at'] ?? 0), (int) ($conversation['last_out_at'] ?? 0));

    return ($last > 0) ? $last : (int) ($conversation['created_at'] ?? 0);
}

/**
 * ws_mail_last_at() in SQL, for a query that names ws_mail_conversations
 * without an alias. Pure.
 *
 * @return string
 */
function ws_mail_last_at_sql()
{
    return 'IF(GREATEST(last_in_at, last_out_at) > 0, GREATEST(last_in_at, last_out_at), created_at)';
}

/**
 * The conditions the list's query reads conversations by, for a query that
 * names ws_mail_conversations without an alias. Pure but for the escaping
 * of the search.
 *
 * @param array  $filters     ws_mail_list_filters()
 * @param int    $viewer_id
 * @param int[]  $channel_ids the channels the reader may read
 * @param string $charset     the connection charset the search folds with
 *                            (ws_search_like_sql()), '' for the plain match
 * @param int[]  $plain_box_ids ws_mail_plain_box_ids(): their conversations
 *                            count as open and held by nobody
 * @return string SQL after WHERE, '' when nothing can match
 */
function ws_mail_list_where($filters, $viewer_id, $channel_ids, $charset = '', $plain_box_ids = array())
{
    $channel_ids = array_values(array_filter(array_map('intval', (array) $channel_ids)));

    if (!$channel_ids) {
        return '';
    }

    $where = array('channel_id IN (' . implode(',', $channel_ids) . ')', 'message_id > 0');
    $plain_box_ids = array_values(array_filter(array_map('intval', (array) $plain_box_ids)));
    $plain = $plain_box_ids ? 'box_id IN (' . implode(',', $plain_box_ids) . ')' : '';
    $support = $plain_box_ids ? 'box_id NOT IN (' . implode(',', $plain_box_ids) . ')' : '';

    // A plain box keeps no status or holder: whatever its columns say, its
    // conversations are open and held by nobody.
    if ($filters['status'] !== 'all') {
        $status = "status = '" . $filters['status'] . "'";

        if ($plain === '') {
            $where[] = $status;
        } elseif ($filters['status'] === 'open') {
            $where[] = '(' . $status . ' OR ' . $plain . ')';
        } else {
            $where[] = $status . ' AND ' . $support;
        }
    }

    if ($filters['holder'] === 'me') {
        $where[] = "assignee_id = '" . (int) $viewer_id . "'" . (($support !== '') ? ' AND ' . $support : '');
    } elseif ($filters['holder'] === 'none') {
        $where[] = ($plain !== '') ? '(assignee_id = 0 OR ' . $plain . ')' : 'assignee_id = 0';
    }

    // Overdue is worked out per box afterwards; only the unanswered of a
    // support box can be.
    if (!empty($filters['overdue'])) {
        $where[] = 'first_reply_at = 0';
        $where[] = "status <> 'closed'";

        if ($support !== '') {
            $where[] = $support;
        }
    }

    if ((int) ($filters['box'] ?? 0) > 0) {
        $where[] = "box_id = '" . (int) $filters['box'] . "'";
    }

    // One priority: only a support box's conversations have one.
    if ((int) ($filters['priority'] ?? 0) > 0) {
        $where[] = "priority = '" . (int) $filters['priority'] . "'" . (($support !== '') ? ' AND ' . $support : '');
    }

    // One transport: a number's box by its own, e-mail every other box.
    $transport = (string) ($filters['transport'] ?? '');

    if (in_array($transport, array('whatsapp', 'sms'), true)) {
        $where[] = "box_id IN (SELECT b.id FROM ws_mail_boxes b WHERE b.transport = '" . $transport . "')";
    } elseif ($transport === 'email') {
        $where[] = "box_id NOT IN (SELECT b.id FROM ws_mail_boxes b WHERE b.transport IN ('whatsapp', 'sms'))";
    }

    // An answer written before the send state is sent (''), as is one read
    // from the box's Sent folder (external).
    $out = "EXISTS (SELECT 1 FROM ws_mail_items i WHERE i.conversation_id = ws_mail_conversations.id AND i.direction = 'out' AND i.send_state IN ";
    $view = (string) ($filters['view'] ?? 'all');

    if ($view === 'incoming') {
        $where[] = 'last_in_at > 0';
    } elseif ($view === 'sent') {
        $where[] = $out . "('', 'sent', 'external'))";
    } elseif ($view === 'unsent') {
        $where[] = $out . "('queued', 'failed', 'later'))";
    }

    // The subject and customer, or the subject, names, addresses, text and
    // file names of a mail.
    $search = (string) ($filters['q'] ?? '');

    if ($search !== '') {
        // A draft kept on the server is not found by its words (mail_drafts.php).
        $drafts_out = function_exists('ws_mail_drafts_excluded_sql') ? ws_mail_drafts_excluded_sql('i') : '1 = 1';
        $drafts_out = ($drafts_out === '1 = 1') ? '' : $drafts_out . ' AND ';
        $where[] = '(' . ws_search_like_sql($search, array('subject', 'customer_name', 'customer_email'), $charset)
            . ' OR EXISTS (SELECT 1 FROM ws_mail_items i WHERE i.conversation_id = ws_mail_conversations.id AND '
            . $drafts_out
            . ws_search_like_sql($search, array('i.subject', 'i.from_name', 'i.from_email', 'i.to_list', 'i.cc_list', 'i.body_text'), $charset) . ')'
            // The files of its mails, by the name they came or left with.
            . ' OR id IN (SELECT i.conversation_id FROM ws_messages m INNER JOIN ws_mail_items i ON i.id = m.sender_id WHERE m.file_id > 0'
            . " AND m.sender_kind = 'mail' AND m.deleted_at = 0 AND " . $drafts_out . ws_search_like_sql($search, array('m.file_name'), $charset) . '))';
    }

    // A conversation the viewer set aside with Remind me later stays out
    // until it comes back (mail_remind.php); a search still finds it.
    $aside = (($search === '') && function_exists('ws_mail_remind_hidden_sql')) ? ws_mail_remind_hidden_sql($viewer_id, ws_mail_remind_ready()) : '';

    if ($aside !== '') {
        $where[] = $aside;
    }

    if (!empty($filters['before'])) {
        $last = ws_mail_last_at_sql();
        list($time, $id) = $filters['before'];
        $where[] = '(' . $last . " < '" . (int) $time . "' OR (" . $last . " = '" . (int) $time . "' AND id < '" . (int) $id . "'))";
    }

    return implode(' AND ', $where);
}

/**
 * The channels that hold e-mail conversations and the reader may read.
 *
 * @param array $viewer
 * @return int[]
 */
function ws_mail_list_channels($viewer)
{
    static $cache = array();

    $key = ws_person_key($viewer['id'] ?? 0);

    if (isset($cache[$key])) {
        return $cache[$key];
    }

    $out = array();

    foreach ((array) db_values("SELECT DISTINCT channel_id FROM ws_mail_conversations") as $channel_id) {
        $channel = ws_channel((int) $channel_id);

        if ($channel && ws_can_read_channel($viewer, $channel)) {
            $out[] = (int) $channel_id;
        }
    }

    return $cache[$key] = $out;
}

// ── From mail_route.php ─────────────────────────────────────────────────

/** The most routes one mailbox keeps. */
define('WS_MAIL_ROUTES_MAX', 10);

/**
 * A route's address as typed, cleaned: "+tag" (letters, digits, dot,
 * dash, underscore) or a whole address, lower case.
 *
 * @param string $value
 * @return string '' when it is neither
 */
function ws_mail_route_match($value)
{
    $value = strtolower(pg_email_one_spelling(trim((string) $value)));

    if (strncmp($value, '+', 1) === 0) {
        return preg_match('/^\+[a-z0-9][a-z0-9._-]{0,63}$/', $value) ? $value : '';
    }

    return ((strlen($value) <= 255) && filter_var($value, FILTER_VALIDATE_EMAIL)) ? $value : '';
}

/**
 * A box's routes as kept in its settings, cleaned.
 *
 * @param array|null $box
 * @return array[] list of match, channel_id
 */
function ws_mail_routes($box)
{
    $settings = ws_mail_box_settings($box);
    $out = array();

    foreach ((array) ($settings['routes'] ?? array()) as $route) {
        $match = ws_mail_route_match(is_array($route) ? ($route['match'] ?? '') : '');
        $channel_id = is_array($route) ? (int) ($route['channel_id'] ?? 0) : 0;

        if (($match !== '') && ($channel_id > 0) && (count($out) < WS_MAIL_ROUTES_MAX)) {
            $out[] = array('match' => $match, 'channel_id' => $channel_id);
        }
    }

    return $out;
}

// ── From mail_settings.php ──────────────────────────────────────────────

/**
 * Are the mailbox tables there (the 2026.11.0 upgrade has run)?
 *
 * @return bool
 */
function ws_mail_ready()
{
    static $ready = null;

    if ($ready === null) {
        $ready = ws_mail_on();
    }

    return $ready;
}

/**
 * A box's settings JSON.
 *
 * @param array|null $box
 * @return array
 */
function ws_mail_box_settings($box)
{
    $settings = $box ? json_decode((string) $box['settings'], true) : null;

    return is_array($settings) ? $settings : array();
}

// ── From refs.php ───────────────────────────────────────────────────────

/**
 * The reader: their workspace rights plus the rights of the other modules a
 * tag can point into. Built from a validate_user() array (booleans), a
 * pg_load_user_row() array or an API owner ('yes' / '1' strings) alike.
 *
 * @param array $user
 * @return array
 */
function ws_viewer($user)
{
    return ws_viewer_rights(ws_rights($user), $user);
}

/**
 * The rights on the site's modules beside the workspace's own, from an
 * account's row read already.
 *
 * @param array $viewer ws_rights(), or at least id, role and member
 * @param array $user   pg_load_user_row(), or its manage_* columns
 * @return array
 */
function ws_viewer_rights($viewer, $user)
{
    $staff = ($viewer['role'] < 3);

    $yes = function ($value) {
        return ($value === true) || ($value === 1) || ($value === '1') || ($value === 'yes');
    };

    $viewer['ecommerce'] = defined('ECOMMERCE') && (ECOMMERCE === true)
        && ($staff || $yes($user['manage_ecommerce'] ?? false));

    $viewer['contacts'] = $staff || $yes($user['manage_contacts'] ?? false);

    $viewer['erp'] = defined('ERP_ENABLED') && ERP_ENABLED
        && ($staff || $yes($user['manage_erp'] ?? false));

    $viewer['erp_cash'] = $viewer['erp'] && ($staff || $yes($user['manage_erp_cash'] ?? false));

    // The accountant's right (manage_erp_readonly), as USER_ERP_READONLY:
    // every ERP record to read, none to change. It sits on the ERP right of
    // the user role; roles 0-2 hold the ERP by their role and never this.
    // Tags and summaries read with 'erp'; every change to ERP data refuses
    // it (ws_change_erp_readonly_refusal()).
    $viewer['erp_readonly'] = !$staff && $yes($user['manage_erp'] ?? false) && $yes($user['manage_erp_readonly'] ?? false);

    $viewer['forms'] = $staff || $yes($user['manage_forms'] ?? false);

    $viewer['calendars'] = $staff || $yes($user['manage_calendars'] ?? false);

    // The user list is the managers' screen (edit_user.php asks for 'manager').
    $viewer['users'] = $staff;

    // E-mail and SMS campaigns (validate_email_access()).
    $viewer['emails'] = $staff || $yes($user['manage_emails'] ?? false);

    // A design's prototype review: administrators and designers, as the
    // Share prototype dialog and its API routes.
    $viewer['designs'] = ($viewer['role'] <= 1);

    return $viewer;
}

// ── From threads.php ────────────────────────────────────────────────────

/**
 * Are the tables there (2026.4.8, 8.83)?
 *
 * @return bool
 */
function ws_threads_ready()
{
    static $ready = null;

    if ($ready === null) {
        $ready = pg_schema_has('ws_threads') && pg_schema_has('ws_thread_copies')
            && (strpos(pg_schema_column_type('ws_channels', 'kind'), "'thread'") !== false);
    }

    return $ready;
}

/**
 * Is this channel a discussion?
 *
 * @param array|null $channel
 * @return bool
 */
function ws_channel_is_thread($channel)
{
    return is_array($channel) && ((string) ($channel['kind'] ?? '') === 'thread');
}

/**
 * The row of a discussion, by its channel.
 *
 * @param int $channel_id
 * @return array|null
 */
function ws_thread($channel_id)
{
    $cache = &ws_thread_rows();

    $channel_id = (int) $channel_id;

    if (($channel_id <= 0) || !ws_threads_ready()) {
        return null;
    }

    $ahead = ws_row_ahead('thread', $channel_id);

    if ($ahead !== false) {
        return $ahead;
    }

    $key = ws_thread_row_key($channel_id);

    if (!array_key_exists($key, $cache)) {
        $row = db_item("SELECT * FROM ws_threads WHERE channel_id = '" . $channel_id . "'");
        $cache[$key] = is_array($row) ? $row : null;
    }

    return $cache[$key];
}

/**
 * The key a ws_threads row is kept under in this request. The generation
 * moves whenever the request writes ws_threads (ws_thread_forget()), so a
 * discussion concluded, followed or purged a moment ago is never answered as
 * it was before; the same after ws_person_ask_again().
 *
 * @param int $channel_id
 * @return string
 */
function ws_thread_row_key($channel_id)
{
    return (int) ($GLOBALS['ws_thread_generation'] ?? 0) . '.' . (int) ($GLOBALS['ws_person_asks'] ?? 0) . ':' . (int) $channel_id;
}

/**
 * The ws_threads rows read in this request.
 *
 * @return array ws_thread_row_key() => row or null, by reference
 */
function &ws_thread_rows()
{
    static $rows = array();

    return $rows;
}

/**
 * Lets ws_thread() answer from rows a list has just read, until the request
 * writes ws_threads.
 *
 * @param array[] $threads whole ws_threads rows
 */
function ws_threads_hold($threads)
{
    $rows = &ws_thread_rows();

    foreach ((array) $threads as $thread) {
        $rows[ws_thread_row_key($thread['channel_id'])] = $thread;
    }
}

/**
 * Makes ws_thread() read the discussions again: called after every write to
 * ws_threads.
 */
function ws_thread_forget()
{
    $GLOBALS['ws_thread_generation'] = ($GLOBALS['ws_thread_generation'] ?? 0) + 1;
}

/**
 * The channel a discussion is about; null for any other channel.
 *
 * @param array|null $channel
 * @return array|null
 */
function ws_thread_parent_channel($channel)
{
    if (!ws_channel_is_thread($channel)) {
        return null;
    }

    $thread = ws_thread($channel['id']);
    $parent = $thread ? ws_channel((int) $thread['parent_channel_id']) : null;

    return ($parent && !ws_channel_is_thread($parent)) ? $parent : null;
}

// ── From mail_reads.php ────────────────────────────────────────────

/**
 * Whether the read marks' table is there (step 11.0.185).
 *
 * @return bool
 */
function ws_mail_reads_ready()
{
    static $ready = null;

    if ($ready === null) {
        $ready = ws_mail_ready() && pg_schema_has('ws_mail_reads');
    }

    return $ready;
}

/**
 * The condition on ws_mail_conversations rows that keeps the unread ones,
 * for a query that names the table without an alias. Pure.
 *
 * @param int $user_id
 * @param int $floor
 * @return string
 */
function ws_mail_unread_sql($user_id, $floor)
{
    // Back from Remind me later and not read since (mail_remind.php).
    $woken = function_exists('ws_mail_remind_woken_sql') ? ws_mail_remind_woken_sql($user_id, ws_mail_remind_ready()) : '';

    // The floor stays an unquoted integer: MySQL 8 compares GREATEST() over
    // a string and an integer as strings, so '950' would beat 1200.

    return (($woken !== '') ? '(' . $woken . ' OR ' : '')
        . "(SELECT MAX(i.id) FROM ws_mail_items i WHERE i.conversation_id = ws_mail_conversations.id AND i.direction = 'in')"
        . " > GREATEST(" . (int) $floor . ", COALESCE((SELECT r.item_id FROM ws_mail_reads r"
        . " WHERE r.conversation_id = ws_mail_conversations.id AND r.user_id = '" . (int) $user_id . "'), 0))"
        . (($woken !== '') ? ')' : '');
}

/**
 * The person's floor, written at the newest mail when they have none.
 *
 * @param int $user_id
 * @return int
 */
function ws_mail_read_floor($user_id)
{
    $floor = db_value("SELECT item_id FROM ws_mail_reads WHERE conversation_id = 0 AND user_id = '" . (int) $user_id . "'");

    if ($floor !== null && $floor !== false) {
        return (int) $floor;
    }

    $newest = (int) db_value("SELECT MAX(id) FROM ws_mail_items");
    ws_mail_read_mark($user_id, 0, $newest);

    return $newest;
}

/**
 * Marks a conversation read up to a mail; a mark never moves back.
 * Conversation 0 is the floor.
 *
 * @param int $user_id
 * @param int $conversation_id
 * @param int $item_id
 * @return void
 */
function ws_mail_read_mark($user_id, $conversation_id, $item_id)
{
    if ((int) $user_id <= 0) {
        return;
    }

    db("INSERT INTO ws_mail_reads (conversation_id, user_id, item_id)
        VALUES ('" . (int) $conversation_id . "', '" . (int) $user_id . "', '" . max(0, (int) $item_id) . "')
        ON DUPLICATE KEY UPDATE item_id = GREATEST(item_id, VALUES(item_id))");

    // Read now: a reminder that brought it back is done (mail_remind.php).
    if (((int) $conversation_id > 0) && function_exists('ws_mail_remind_read')) {
        ws_mail_remind_read($user_id, $conversation_id);
    }
}

/**
 * How many open conversations of the channels a person reads are unread
 * for them: the number on the E-mails tile of the menu. Every conversation
 * of a plain box counts as open.
 *
 * @param array $viewer
 * @return int
 */
function ws_mail_unread_count($viewer)
{
    if (!ws_mail_reads_ready() || empty($viewer['member'])) {
        return 0;
    }

    $where = ws_mail_list_where(array('view' => 'all', 'status' => 'open', 'holder' => 'all', 'overdue' => false), (int) $viewer['id'], ws_mail_list_channels($viewer), '', ws_mail_plain_box_ids());

    if ($where === '') {
        return 0;
    }

    return (int) db_value("SELECT COUNT(*) FROM ws_mail_conversations WHERE " . $where
        . " AND " . ws_mail_unread_sql((int) $viewer['id'], ws_mail_read_floor((int) $viewer['id'])));
}

// ── From mail_remind.php ───────────────────────────────────────────

/** The kind of a reminder set with Remind me later. */
define('WS_MAIL_REMIND_LATER', 'later');

/**
 * Whether reminders can be kept (the table ws_mail_reminders). Asked by
 * name only, so the general job may call it before the Workspace loads.
 *
 * @return bool
 */
function ws_mail_remind_ready()
{
    static $ready = null;

    if ($ready === null) {
        $ready = function_exists('pg_schema_has') && pg_schema_has('ws_mail_reminders');
    }

    return $ready;
}

/**
 * The condition on ws_mail_conversations rows that leaves out the ones the
 * person set aside and that have not come back yet. Pure but for whether
 * the table is there; '' without it.
 *
 * @param int  $user_id
 * @param bool $ready ws_mail_remind_ready()
 * @return string SQL
 */
function ws_mail_remind_hidden_sql($user_id, $ready)
{
    if (!$ready || ((int) $user_id <= 0)) {
        return '';
    }

    return "NOT EXISTS (SELECT 1 FROM ws_mail_reminders mr WHERE mr.conversation_id = ws_mail_conversations.id"
        . " AND mr.user_id = '" . (int) $user_id . "' AND mr.kind = '" . WS_MAIL_REMIND_LATER . "' AND mr.woken_at = 0)";
}

/**
 * The condition that keeps a conversation whose reminder came back and
 * the person has not read since: it reads unread. Pure but for whether the
 * table is there; '' without it.
 *
 * @param int  $user_id
 * @param bool $ready ws_mail_remind_ready()
 * @return string SQL
 */
function ws_mail_remind_woken_sql($user_id, $ready)
{
    if (!$ready || ((int) $user_id <= 0)) {
        return '';
    }

    return "EXISTS (SELECT 1 FROM ws_mail_reminders mr WHERE mr.conversation_id = ws_mail_conversations.id"
        . " AND mr.user_id = '" . (int) $user_id . "' AND mr.kind = '" . WS_MAIL_REMIND_LATER . "' AND mr.woken_at > 0)";
}

/**
 * The person read the conversation (its pane, its card in a channel): a
 * reminder that came back is done. One waiting for its time stays.
 *
 * @param int $user_id
 * @param int $conversation_id 0 for every conversation (Mark all as read)
 * @return void
 */
function ws_mail_remind_read($user_id, $conversation_id)
{
    if (((int) $user_id <= 0) || !ws_mail_remind_ready()) {
        return;
    }

    db("DELETE FROM ws_mail_reminders WHERE user_id = '" . (int) $user_id . "' AND kind = '" . WS_MAIL_REMIND_LATER . "' AND woken_at > 0"
        . (((int) $conversation_id > 0) ? " AND conversation_id = '" . (int) $conversation_id . "'" : ''));
}

/**
 * ws_mail_remind_read() for several conversations. Most often none of them
 * has such a reminder, and then nothing is written.
 *
 * @param int   $user_id
 * @param int[] $conversation_ids
 * @return void
 */
function ws_mail_reminds_read($user_id, $conversation_ids)
{
    $conversation_ids = array_filter(array_map('intval', (array) $conversation_ids));

    if (((int) $user_id <= 0) || !$conversation_ids || !ws_mail_remind_ready()) {
        return;
    }

    $ids = array_map('intval', (array) db_values("SELECT id FROM ws_mail_reminders WHERE user_id = '" . (int) $user_id . "' AND kind = '" . WS_MAIL_REMIND_LATER . "' AND woken_at > 0
        AND conversation_id IN (" . implode(',', $conversation_ids) . ")"));

    // woken_at is asked again: one set anew meanwhile is waiting, not done.
    if ($ids) {
        db("DELETE FROM ws_mail_reminders WHERE id IN (" . implode(',', $ids) . ") AND woken_at > 0");
    }
}

// ── From mail_drafts.php ───────────────────────────────────────────

/** The send_state of a draft. */
define('WS_MAIL_DRAFT_STATE', 'draft');

/**
 * Whether drafts can be kept: the send state of 11.0.185.
 *
 * @return bool
 */
function ws_mail_drafts_ready()
{
    return function_exists('ws_mail_send_ready') && ws_mail_send_ready();
}

/**
 * The SQL that leaves drafts out of a read of ws_mail_items; before the
 * send state is kept there are none, and the column is not there to name.
 *
 * @param string $alias the table's alias, '' for none
 * @param bool   $ready whether the send state is kept; null asks
 * @return string
 */
function ws_mail_drafts_excluded_sql($alias = '', $ready = null)
{
    if (!(($ready === null) ? ws_mail_drafts_ready() : $ready)) {
        return '1 = 1';
    }

    $column = (($alias !== '') ? $alias . '.' : '') . 'send_state';

    return $column . " <> '" . WS_MAIL_DRAFT_STATE . "'";
}

// ── From mail_status.php ───────────────────────────────────────────

/**
 * Whether a box is a support box: its conversations get a status and a
 * holder, the first-answer time and the automatic answer. Settings JSON key
 * support; a box saved before the key existed is one. A plain box only
 * reads and answers: its conversations count as open and held by nobody.
 *
 * @param array|null $box ws_mail_boxes row (settings)
 * @return bool
 */
function ws_mail_box_is_support($box)
{
    $settings = is_array($box) ? json_decode((string) ($box['settings'] ?? ''), true) : null;

    return !is_array($settings) || !array_key_exists('support', $settings) || !empty($settings['support']);
}

/**
 * The ids of the plain boxes (ws_mail_box_is_support()), read once a
 * request, for the lists' status and holder filters.
 *
 * @return int[]
 */
function ws_mail_plain_box_ids()
{
    static $ids = null;

    if ($ids === null) {
        $ids = array();

        foreach ((array) db_items("SELECT id, settings FROM ws_mail_boxes") as $box) {
            if (!ws_mail_box_is_support($box)) {
                $ids[] = (int) $box['id'];
            }
        }
    }

    return $ids;
}

// ── From mail_send.php ─────────────────────────────────────────────

/**
 * Days back ws_mail_send_orphans_run() looks for a waiting mail whose queue
 * row is gone; under the seven days the queue keeps a sent row.
 */
define('WS_MAIL_SEND_ORPHAN_DAYS', 6);

/**
 * The outgoing mails that wait on a queue row that is gone: what the general
 * job's look (ws_mail_send_orphans_due()) and its pass
 * (ws_mail_send_orphans_run()) read. Pure.
 *
 * @param int $now
 * @return string SQL from FROM on, the items as i
 */
function ws_mail_send_orphans_from($now)
{
    return "FROM ws_mail_items AS i
        LEFT JOIN mail_outbox AS o ON o.id = i.outbox_id
        WHERE
            i.created_at > '" . ((int) $now - WS_MAIL_SEND_ORPHAN_DAYS * 86400) . "'
            AND i.direction = 'out'
            AND i.send_state = 'queued'
            AND i.outbox_id > 0
            AND o.id IS NULL";
}

/**
 * Whether the send state is kept: the columns of 11.0.185. Before that
 * step has run nothing is sent or changed from here.
 *
 * @return bool
 */
function ws_mail_send_ready()
{
    return function_exists('ws_mail_ready') && ws_mail_ready() && pg_schema_has('ws_mail_items', 'send_state');
}

// ── From commands.php ──────────────────────────────────────────────

/**
 * A search phrase as an SQL condition over some columns, with the fold of
 * ws_fold(): one of the columns holds the phrase as typed, or under Turkish
 * case rules, or with İ, I, ı and i as one letter (pg_list_search_where()'s
 * three alternatives, so "plani" and "PLANI" find "Planı"). The values are
 * escaped into the text, % and _ stand for themselves. '' for an empty
 * phrase. Pure but for the escaping.
 *
 * @param string   $search
 * @param string[] $columns SQL expressions
 * @param string   $charset the connection charset CONVERT() names
 *                          (pg_list_search_connection_charset()), '' for the
 *                          plain match only
 * @return string "(… OR …)" or ''
 */
function ws_search_like_sql($search, $columns, $charset)
{
    $search = trim((string) $search);

    if ($search === '') {
        return '';
    }

    $where = pg_list_search_where(array($search), $columns, array(), (string) $charset);
    $sql = pg_db_bind($where['sql'], $where['params'], 'escape');

    return ($sql === null) ? '(1 = 0)' : $sql;
}
