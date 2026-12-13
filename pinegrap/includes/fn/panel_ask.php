<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Asking an assistant from the panel: which assistants of ws_assistants()
 * may be asked, in which channel the person writes in, the chat box's texts
 * and the browser storage key that keeps a talk's ids. The dashboard's
 * Assistant card draws the chat (assets/js/pg_ask_talk.js); its lines are
 * Workspace messages sent through ws_send, which checks the channel, the
 * person and the assistant's limits again. Nothing here writes.
 *
 * The functions keep the names they had in the card's file
 * (includes/dashboard/v2/cards/ai.php), so its callers and tests read them
 * unchanged.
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
 * The longest text the card's job box and the chat box take, in characters.
 */
if (!defined('PG_DASHBOARD_V2_AI_JOB_MAX')) {
    define('PG_DASHBOARD_V2_AI_JOB_MAX', 2000);
}

/**
 * The channels a message from the card may go to, in the order they are
 * tried: the one the person last asked an assistant in (Claude, when
 * $claude), then the oldest public ones; only unarchived channels the person
 * may post in.
 *
 * @param array $viewer ws_viewer()
 * @param bool  $claude the last channel the person asked Claude in
 * @return array[] ws_channel() rows
 */
function pg_dashboard_v2_ai_channels($viewer, $claude = false)
{
    $ids = array();
    $last = (int) db_value("SELECT channel_id FROM ws_ai_requests
        WHERE requested_by = '" . (int) $viewer['id'] . "' AND channel_id > 0" . ($claude ? ws_claude_only() : '') . "
        ORDER BY id DESC LIMIT 1");

    if ($last > 0) {
        $ids[] = $last;
    }

    foreach ((array) db_values("SELECT id FROM ws_channels WHERE kind = 'public' AND archived_at = 0 ORDER BY id LIMIT 20") as $id) {
        $ids[] = (int) $id;
    }

    $channels = array();

    foreach (array_unique($ids) as $id) {
        $channel = ws_channel($id);

        if ($channel && ((int) ($channel['archived_at'] ?? 0) === 0) && ws_can_post_channel($viewer, $channel)) {
            $channels[] = $channel;
        }
    }

    return $channels;
}

/**
 * How long the text after an assistant's tag may be: the box's own limit,
 * or what a message leaves beside the tag when that is less. Pure.
 *
 * @param string $prefix      the tag and its space
 * @param int    $message_max the longest message the Workspace takes
 * @return int
 */
function pg_dashboard_v2_ai_chat_max($prefix, $message_max)
{
    return max(0, min(PG_DASHBOARD_V2_AI_JOB_MAX, (int) $message_max - mb_strlen((string) $prefix)));
}

/**
 * The assistants the chat box offers, each with the first channel in the
 * order where it may be asked: those of ws_assistants() with a tag that asks
 * them, in a channel the person may write in. Pure.
 *
 * @param array $assistants  ws_assistants()
 * @param array $channels    pg_dashboard_v2_ai_channels(): id, name
 * @param array $askable     key => tag, channels (ids where it may be asked)
 * @param int   $message_max the longest message the Workspace takes
 * @return array[] key, name, avatar, channel_id, channel, prefix, max, note, sent
 */
function pg_dashboard_v2_ai_chat_options($assistants, $channels, $askable, $message_max)
{
    $options = array();

    foreach ((array) $assistants as $key => $assistant) {
        $tag = (string) ($askable[$key]['tag'] ?? '');
        $ids = array_map('intval', (array) ($askable[$key]['channels'] ?? array()));

        if ($tag === '') {
            continue;
        }

        foreach ((array) $channels as $channel) {
            if (!in_array((int) $channel['id'], $ids, true)) {
                continue;
            }

            $prefix = $tag . ' ';
            $max = pg_dashboard_v2_ai_chat_max($prefix, $message_max);

            if ($max > 0) {
                $name = (string) ($assistant['name'] ?? $key);
                $options[] = array(
                    'key'        => (string) $key,
                    'name'       => $name,
                    'avatar'     => (string) ($assistant['avatar'] ?? ''),
                    'channel_id' => (int) $channel['id'],
                    'channel'    => (string) $channel['name'],
                    'prefix'     => $prefix,
                    'max'        => $max,
                    'note'       => lang(array('string' => 'The conversation is kept in the #{var:1} channel of the Workspace, where everybody who reads it sees it.', 'vars' => $channel['name'])),
                    'sent'       => lang(array('string' => 'Sent to #{var:1}. The answer shows here when it comes.', 'vars' => $channel['name'])),
                );
            }

            break;
        }
    }

    return $options;
}

/**
 * The chat box: the assistants to pick from and its texts, or the line
 * saying there is nobody to ask. Pure.
 *
 * @param array  $options pg_dashboard_v2_ai_chat_options()
 * @param string $store   pg_dashboard_v2_ai_chat_store(): where the browser
 *                        keeps the talk's ids
 * @return array
 */
function pg_dashboard_v2_ai_chat($options, $store = '')
{
    if (empty($options)) {
        return array(
            'options' => array(),
            'none'    => lang('There is no assistant you may ask in a channel you write in.'),
        );
    }

    return array(
        'options'     => array_values($options),
        'none'        => '',
        'title'       => lang('Chat with an assistant'),
        'label'       => lang('Your message'),
        'pick'        => lang('Assistant'),
        'placeholder' => lang('Write a message'),
        'send'        => lang('Send'),
        'wait'        => lang('Waiting for the answer…'),
        'late'        => lang('No answer yet. It will be in the channel when it comes.'),
        'open'        => lang('Open it'),
        'failed'      => lang('That could not be sent. Please try again.'),
        'you'         => lang('You'),
        'new'         => lang('New chat'),
        'store'       => (string) $store,
    );
}

/**
 * The browser storage key under which the chat box keeps a talk's ids, one
 * per site and person: the site's path tells sites on one host apart (the
 * browser already keeps hosts apart). Pure.
 *
 * @param string $path    the site's path (PATH)
 * @param int    $user_id
 * @return string
 */
function pg_dashboard_v2_ai_chat_store($path, $user_id)
{
    return 'pg_dash_ai_chat_' . substr(sha1((string) $path . '|' . (int) $user_id), 0, 16);
}

/**
 * What asks each assistant by a message, and the channels of $channels
 * where it may be asked: Claude and Pinegrap AI by their channel switch, an
 * MCP alias where Pinegrap AI may be asked, a registry agent where the
 * channel allows it. ws_send checks all of it again.
 *
 * @param array $assistants ws_assistants()
 * @param array $channels   pg_dashboard_v2_ai_channels()
 * @return array key => tag, channels
 */
function pg_dashboard_v2_ai_chat_askable($assistants, $channels)
{
    $claude = ws_claude_ready();
    $ai = function_exists('ws_ai_ready') && ws_ai_ready();
    $askable = array();
    $agents = array();

    foreach ((array) $channels as $channel) {
        $agents[(int) $channel['id']] = function_exists('ws_agent_channel_rows')
            ? array_map('intval', array_column(ws_agent_channel_rows((int) $channel['id']), 'id'))
            : array();
    }

    foreach ((array) $assistants as $key => $assistant) {
        $key = (string) $key;
        $tag = '';
        $where = null;

        if ($key === 'claude') {
            $tag = $claude ? ws_claude_tag() : '';
            $where = 'ws_claude_channel_allowed';
        } elseif ($key === 'ai') {
            $tag = $ai ? ws_ai_tag() : '';
            $where = 'ws_ai_channel_allowed';
        } elseif (strpos($key, 'mcp:') === 0) {
            $tag = (string) ($assistant['handle'] ?? '');
            $where = 'ws_ai_channel_allowed';
        } elseif (((int) ($assistant['agent_id'] ?? 0) > 0) && ((int) ($assistant['app_id'] ?? 0) > 0)) {
            $tag = '<@app:' . (int) $assistant['app_id'] . '>';
        }

        if ($tag === '') {
            continue;
        }

        $ids = array();

        foreach ((array) $channels as $channel) {
            $allowed = ($where !== null)
                ? $where($channel)
                : in_array((int) $assistant['agent_id'], $agents[(int) $channel['id']], true);

            if ($allowed) {
                $ids[] = (int) $channel['id'];
            }
        }

        $askable[$key] = array('tag' => $tag, 'channels' => $ids);
    }

    return $askable;
}

/**
 * How long the top bar trusts what it learned of the site's registered
 * agents, in seconds: the question costs a query, asked once a session in
 * that time rather than on every screen.
 */
if (!defined('PG_PANEL_ASK_AGENTS_TTL')) {
    define('PG_PANEL_ASK_AGENTS_TTL', 600);
}

/**
 * Is the top bar's "Ask the assistant" button drawn? For a member of the
 * Workspace while the site has an assistant switched on: Pinegrap AI or
 * Claude with its application (the config row init.php has already read),
 * or a registered agent. Whether the person has a channel to ask in is
 * learned when the drawer opens (pg_panel_ask_open()). Pure.
 *
 * @param array|null $rights ws_rights() of the person, null without the Workspace
 * @param array|null $config the config row
 * @param bool       $agents the site has an active registered agent
 * @return bool
 */
function pg_panel_ask_shown($rights, $config, $agents)
{
    if (empty($rights['member'])) {
        return false;
    }

    $config = is_array($config) ? $config : array();

    foreach (array('ws_ai', 'ws_claude') as $prefix) {
        if (((int) ($config[$prefix . '_enabled'] ?? 0) === 1) && ((int) ($config[$prefix . '_app_id'] ?? 0) > 0)) {
            return true;
        }
    }

    return (bool) $agents;
}

/**
 * Whether the site has an active registered agent, as the session last
 * learned it: asked again once PG_PANEL_ASK_AGENTS_TTL has gone by, so a
 * screen load normally runs no query for it. A missing table answers no.
 *
 * @return bool
 */
function pg_panel_ask_agents()
{
    $now = time();
    $kept = $_SESSION['pg_panel_ask_agents'] ?? null;

    if (is_array($kept) && isset($kept[0], $kept[1]) && ((int) $kept[0] > $now - PG_PANEL_ASK_AGENTS_TTL) && ((int) $kept[0] <= $now)) {
        return (bool) $kept[1];
    }

    // Raw and silent: the db() helpers treat a failed query as fatal, and a
    // site before the agent registry has no table.
    $result = @mysqli_query(db::$con, "SELECT 1 FROM ws_agents WHERE kind IN ('app', 'model') AND status = 'active' LIMIT 1");
    $agents = ($result && (mysqli_num_rows($result) > 0));

    if (session_status() === PHP_SESSION_ACTIVE) {
        $_SESSION['pg_panel_ask_agents'] = array($now, $agents ? 1 : 0);
    }

    return $agents;
}

/**
 * The top bar's button, a navbar-nav list printed just before the bell's.
 * Below 576 px it is hidden (backend.src.css) and the account menu's item
 * (pg_panel_ask_menu_row()) opens the same drawer. It carries the record the
 * screen named (pg_panel_ask_subject()), which the drawer script reads.
 *
 * @return string HTML
 */
function pg_panel_ask_button()
{
    $label = h(lang('Ask the assistant'));

    return '
                <ul class="navbar-nav pg-ask-nav">
                    <li class="nav-item no-popover" title="' . $label . '">
                        <button type="button" id="ask_toggle" class="nav-link nav-link-sm no-popover" data-bs-toggle="drawer" data-bs-target="#ask_assistant" aria-controls="ask_assistant" aria-haspopup="dialog"' . pg_panel_ask_subject_attributes(pg_panel_ask_subject_pair()) . '>
                            <span class="visually-hidden">' . $label . '</span>
                            <span class="bi bi-stars" aria-hidden="true"></span>
                        </button>
                    </li>
                </ul>';
}

/**
 * The account menu's item that opens the drawer, shown below 576 px only,
 * where the bar has no room for the button (assets/js/pg_ask_drawer.js
 * answers the click).
 *
 * @return string HTML
 */
function pg_panel_ask_menu_row()
{
    return '
                            <li class="sm:d-none pg-ask-menu-row"><a class="menu-item" href="#" role="button" aria-haspopup="dialog" aria-controls="ask_assistant" data-pg-ask-open><i class="bi bi-stars" aria-hidden="true"></i><span class="pg-um-text">' . h(lang('Ask the assistant')) . '</span></a></li>';
}

/**
 * The drawer at the right edge, printed beside the bell's and never inside
 * .navbar (Bootstrap hides a drawer inside one on a resize). Its head holds
 * the title, the slot "New chat" is put in and Close; the body the reading
 * line until ask_assistant_open answers, then the talk pgAskTalk.mount()
 * draws; the foot the field and its note.
 *
 * @return string HTML
 */
function pg_panel_ask_drawer()
{
    $close = h(lang('Close'));

    return '
        <dialog class="drawer drawer-end pg-ask-drawer pg-print-none" id="ask_assistant" aria-labelledby="pg_ask_title" data-pg-ask-failed="' . h(lang('An error occurred.')) . '">
            <div class="drawer-header pg-ask-head">
                <h2 class="drawer-title pg-title-section" id="pg_ask_title">' . h(lang('Ask the assistant')) . '</h2>
                <span class="pg-ask-tools"></span>
                <button type="button" class="pg-icon-button pg-ask-close no-popover" data-bs-dismiss="drawer" aria-label="' . $close . '" title="' . $close . '"><i class="bi bi-x-lg" aria-hidden="true"></i></button>
            </div>
            <div class="drawer-body pg-ask-body">
                <p class="pg-text-meta pg-ask-loading" role="status"><span class="spinner-border spinner-border-sm" aria-hidden="true"></span><span>' . h(lang('Loading...')) . '</span></p>
            </div>
            <div class="drawer-footer pg-ask-foot" hidden></div>
        </dialog>';
}

/**
 * What the drawer draws when it first opens (api.php ask_assistant_open):
 * the same chat the dashboard's Assistant card gets, for the person signed
 * in, under the card's gate.
 *
 * The record the screen named comes as its kind and id alone; it is
 * resolved for the asker (pg_panel_ask_about()) and answered as about, or
 * not at all when the person may not open it. Nothing is asked about a
 * record while there is nobody to ask.
 *
 * @param array  $user validate_user()
 * @param string $kind the record's kind (data-pg-ask-kind), '' for none
 * @param int    $id   its id (data-pg-ask-id)
 * @return array a respond() answer
 */
function pg_panel_ask_open($user, $kind = '', $id = 0)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/widgets.php');

    if (pg_dashboard_workspace_rights($user) === null) {
        return array('status' => 'error', 'message' => lang('Access denied'));
    }

    $viewer = ws_viewer($user);
    $assistants = ws_assistants();
    $channels = pg_dashboard_v2_ai_channels($viewer);
    $chat = pg_dashboard_v2_ai_chat(
        pg_dashboard_v2_ai_chat_options($assistants, $channels, pg_dashboard_v2_ai_chat_askable($assistants, $channels), defined('WS_MESSAGE_MAX') ? WS_MESSAGE_MAX : 4000),
        pg_dashboard_v2_ai_chat_store(defined('PATH') ? PATH : '/', (int) $user['id'])
    );
    $data = array('chat' => $chat);
    $pair = pg_panel_ask_subject_of($kind, $id);

    if ($pair && !empty($chat['options'])) {
        $types = ws_ref_types($viewer);
        $resolved = isset($types[$pair['kind']])
            ? ws_refs_resolve($viewer, array(array('sigil' => '#', 'type' => $pair['kind'], 'id' => $pair['id'])))
            : array();
        $about = pg_panel_ask_about($types, $pair['kind'], $pair['id'], $resolved);

        if ($about) {
            $data['about'] = $about;
        }
    }

    return array('status' => 'success', 'data' => $data);
}

/**
 * The record kinds a panel screen names to the drawer, each with the screen
 * that names it: the screen its tag opens (ws_refs_resolve()), and for a
 * page the panel's editor of it. A file (no screen of its own in the panel)
 * and the Workspace's own kinds (asked in the Workspace) are not here;
 * tests/panel_ask_test.php holds those with their reasons. Pure.
 *
 * @return array kind => screen file
 */
function pg_panel_ask_kinds()
{
    return array(
        'order'          => 'view_order.php',
        'product'        => 'edit_product.php',
        'product_group'  => 'edit_product_group.php',
        'offer'          => 'edit_offer.php',
        'cart_quote'     => 'view_cart_quotes.php',
        'contact'        => 'edit_contact.php',
        'user_account'   => 'edit_user.php',
        'erp_account'    => 'edit_erp_account.php',
        'invoice'        => 'edit_erp_invoice.php',
        'waybill'        => 'edit_erp_waybill.php',
        'receipt'        => 'erp_receipt.php',
        'edoc'           => 'erp_inbox_document.php',
        'erp_quote'      => 'edit_erp_quote.php',
        'form'           => 'edit_submitted_form.php',
        'calendar_event' => 'edit_calendar_event.php',
        'booking'        => 'edit_booking.php',
        'page'           => 'edit_page.php',
    );
}

/**
 * A kind and an id as a record a screen may name, or null: a kind of
 * pg_panel_ask_kinds() and an id above 0 (a record not yet saved has none).
 * Pure.
 *
 * @param mixed $kind
 * @param mixed $id
 * @return array|null kind, id
 */
function pg_panel_ask_subject_of($kind, $id)
{
    if (!is_string($kind) || !isset(pg_panel_ask_kinds()[$kind]) || !is_scalar($id) || !preg_match('/^[1-9][0-9]{0,9}$/', (string) $id)) {
        return null;
    }

    return array('kind' => $kind, 'id' => (int) $id);
}

/**
 * Names the record a screen shows, called before pg_page_shell() prints the
 * header: the top bar's button then carries its kind and id, and nothing
 * else of the screen. Another kind, or an id of 0, names nothing.
 *
 * @param string $kind a key of pg_panel_ask_kinds()
 * @param int    $id
 * @return void
 */
function pg_panel_ask_subject($kind, $id)
{
    pg_panel_ask_subject_pair(pg_panel_ask_subject_of($kind, $id), true);
}

/**
 * The record this request's screen named, or null; with $set, it is
 * replaced by $pair first.
 *
 * @param array|null $pair pg_panel_ask_subject_of()
 * @param bool       $set
 * @return array|null kind, id
 */
function pg_panel_ask_subject_pair($pair = null, $set = false)
{
    static $named = null;

    if ($set) {
        $named = $pair;
    }

    return $named;
}

/**
 * The button's attributes for a named record, '' for none. Pure.
 *
 * @param array|null $pair pg_panel_ask_subject_of()
 * @return string HTML
 */
function pg_panel_ask_subject_attributes($pair)
{
    if (!$pair) {
        return '';
    }

    return ' data-pg-ask-kind="' . h($pair['kind']) . '" data-pg-ask-id="' . (int) $pair['id'] . '"';
}

/**
 * What the drawer shows of the record a screen named, or null when it shows
 * nothing: the kind must be one the person may tag (ws_ref_types()) and the
 * record one ws_refs_resolve() resolved for them, still there. The tag is all
 * a line carries of it. Pure.
 *
 * @param array $types    ws_ref_types() of the asker
 * @param string $kind
 * @param int    $id
 * @param array  $resolved ws_refs_resolve() of the asker for that tag
 * @return array|null kind, id, tag, label, text, icon, note, remove
 */
function pg_panel_ask_about($types, $kind, $id, $resolved)
{
    $pair = pg_panel_ask_subject_of($kind, $id);

    if (!$pair || empty($types[$pair['kind']]['record'])) {
        return null;
    }

    $row = $resolved[$pair['kind'] . ':' . $pair['id']] ?? null;

    if (!is_array($row) || empty($row['known']) || !empty($row['gone']) || (trim((string) ($row['label'] ?? '')) === '')) {
        return null;
    }

    $label = trim((string) $row['label']);

    return array(
        'kind'   => $pair['kind'],
        'id'     => $pair['id'],
        'tag'    => '<#' . $pair['kind'] . ':' . $pair['id'] . '>',
        'label'  => $label,
        'text'   => lang(array('string' => 'About: {var:1}', 'vars' => $label)),
        'icon'   => (string) ($types[$pair['kind']]['icon'] ?? ''),
        'note'   => lang('The assistant reads what is saved, not what you are typing.'),
        'remove' => lang('Remove'),
    );
}
