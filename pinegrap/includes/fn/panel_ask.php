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
 * The sentence the drawer shows once before a person's first question in a
 * browser, one for each assistant to pick (its channel named), with its
 * button; null while there is nobody to ask. The browser remembers it was
 * seen under $store, never on the server. Pure.
 *
 * @param array  $options pg_dashboard_v2_ai_chat_options()
 * @param string $store   pg_panel_ask_notice_store()
 * @return array|null lines (in the options' order), ok, store
 */
function pg_panel_ask_notice($options, $store)
{
    if (empty($options) || ((string) $store === '')) {
        return null;
    }

    $lines = array();

    foreach (array_values($options) as $option) {
        $lines[] = lang(array('string' => 'Your question and the record or list it names go to the assistant\'s model. The talk is kept in #{var:1}; everybody who reads it sees it.', 'vars' => (string) $option['channel']));
    }

    return array('lines' => $lines, 'ok' => lang('Got it'), 'store' => (string) $store);
}

/**
 * The browser storage key that remembers the drawer's sentence was seen:
 * beside the talk's key (pg_dashboard_v2_ai_chat_store()), one per site and
 * person, and never the same, so "New chat", which empties the talk's key,
 * does not bring the sentence back. Pure.
 *
 * @param string $path    the site's path (PATH)
 * @param int    $user_id
 * @return string
 */
function pg_panel_ask_notice_store($path, $user_id)
{
    return 'pg_ask_notice_' . substr(sha1('notice|' . (string) $path . '|' . (int) $user_id), 0, 16);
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
 * Workspace who may use the assistants (ws_user_may_use_assistants(), asked
 * for the person ws_rights() names) while the site has an assistant
 * switched on: Pinegrap AI or Claude with its application (the config row
 * init.php has already read), or a registered agent. Whether the person has
 * a channel to ask in is learned when the drawer opens
 * (pg_panel_ask_open()).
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

    // "May use assistants" switched off: no button and no account menu row.
    if (isset($rights['id']) && function_exists('ws_user_may_use_assistants') && !ws_user_may_use_assistants((int) $rights['id'])) {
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
 * The top bar's button, a navbar-nav list printed just before the bell's:
 * a toggle of the Assistant column (#assistant_panel,
 * includes/fn/assistant_panel.php), pressed while it is open. Below 576 px
 * it is hidden (backend.src.css) and the account menu's item
 * (pg_panel_ask_menu_row()) opens the column. It carries the record the
 * screen named (pg_panel_ask_subject()), or else the list or report it
 * shows (pg_panel_ask_view()), which the column's script reads.
 *
 * @param bool $open the column is open
 * @return string HTML
 */
function pg_panel_ask_button($open = false)
{
    $label = h(lang('Ask the assistant'));

    return '
                <ul class="navbar-nav pg-ask-nav">
                    <li class="nav-item no-popover" title="' . $label . '">
                        <button type="button" id="ask_toggle" class="nav-link nav-link-sm no-popover" aria-controls="assistant_panel" aria-pressed="' . ($open ? 'true' : 'false') . '" data-pg-assistant-toggle' . pg_panel_ask_screen_attributes() . '>
                            <span class="visually-hidden">' . $label . '</span>
                            <span class="bi bi-stars" aria-hidden="true"></span>
                        </button>
                    </li>
                </ul>';
}

/**
 * The account menu's item that opens the column, shown below 576 px only,
 * where the bar has no room for the button
 * (assets/js/pg_assistant_panel.js answers the click).
 *
 * @return string HTML
 */
function pg_panel_ask_menu_row()
{
    return '
                            <li class="sm:d-none pg-ask-menu-row"><a class="menu-item" href="#" role="button" aria-controls="assistant_panel" data-pg-assistant-open><i class="bi bi-stars" aria-hidden="true"></i><span class="pg-um-text">' . h(lang('Ask the assistant')) . '</span></a></li>';
}

/**
 * The drawer at the right edge, which the top bar no longer prints: the
 * Assistant column (includes/fn/assistant_panel.php) took its place; it
 * goes with assets/js/pg_ask_drawer.js. Never inside .navbar (Bootstrap
 * hides a drawer inside one on a resize). Its head holds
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
 * The sentence before the first question (pg_panel_ask_notice()) comes with
 * it; the card's data has none, its note already says where the talk is.
 *
 * A list or report screen comes as its source alone (data-pg-ask-source):
 * answered as view, with the chip's words, only when the person may read
 * that kind or open that report (pg_panel_ask_view_about()). The line itself
 * stays on the button the server drew.
 *
 * @param array  $user   validate_user()
 * @param string $kind   the record's kind (data-pg-ask-kind), '' for none
 * @param int    $id     its id (data-pg-ask-id)
 * @param string $source the screen's source (data-pg-ask-source), '' for none
 * @return array a respond() answer
 */
function pg_panel_ask_open($user, $kind = '', $id = 0, $source = '')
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
    $notice = pg_panel_ask_notice($chat['options'], pg_panel_ask_notice_store(defined('PATH') ? PATH : '/', (int) $user['id']));

    if ($notice) {
        $data['notice'] = $notice;
    }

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
    } elseif (!$pair && !empty($chat['options']) && pg_panel_ask_view_source_of($source)) {
        $view = pg_panel_ask_view_about($source, ws_ref_types($viewer), pg_panel_ask_owner_scopes($user), pg_panel_ask_erp_on());

        if ($view) {
            $data['view'] = $view;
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

/**
 * The longest line a list or report screen names itself with, in
 * characters.
 */
if (!defined('PG_PANEL_ASK_VIEW_MAX')) {
    define('PG_PANEL_ASK_VIEW_MAX', 300);
}

/**
 * The list and report screens that name themselves to the drawer, each with
 * what an assistant reads it with: a record kind search_records looks for
 * (a key of ws_ref_types()), or report:<key> of ws_report_ai_catalogue()
 * that read_report reads. A screen whose rows or figures no tool reads is
 * not here; tests/panel_ask_test.php holds those with their reasons. Pure.
 *
 * The Visitors overview names the visitors report: its Traffic, Content and
 * Google Search sections are read_report's traffic, top_content and search,
 * under the same right.
 *
 * @return array screen file => source
 */
function pg_panel_ask_view_screens()
{
    return array(
        'view_orders.php'          => 'order',
        'view_products.php'        => 'product',
        'view_offers.php'          => 'offer',
        'view_contacts.php'        => 'contact',
        'view_users.php'           => 'user_account',
        'view_submitted_forms.php' => 'form',
        'view_bookings.php'        => 'booking',
        'view_pages.php'           => 'page',
        'erp_invoices.php'         => 'invoice',
        'erp_accounts.php'         => 'erp_account',
        'erp_waybills.php'         => 'waybill',
        'erp_quotes.php'           => 'erp_quote',
        'view_order_report.php'    => 'report:sales',
        'visitors.php'             => 'report:visitors',
        'search_console.php'       => 'report:search',
        'view_not_found_log.php'   => 'report:not_found',
        'erp_vat_report.php'       => 'report:vat',
        'erp_profit.php'           => 'report:profit',
        'erp_aging.php'            => 'report:aging',
    );
}

/**
 * A source as one a screen may name, or ''. Pure.
 *
 * @param mixed $source
 * @return string
 */
function pg_panel_ask_view_source_of($source)
{
    return (is_string($source) && in_array($source, pg_panel_ask_view_screens(), true)) ? $source : '';
}

/**
 * The line a list or report screen names itself with: its name as its
 * heading reads, then each filter with a value as "Label: Value", joined by
 * a middle dot, on one line of at most PG_PANEL_ASK_VIEW_MAX characters
 * ("Orders · Status: Unpaid · Period: This month"). A filter left at its
 * "all" value is passed as '' and left out. A list's search text is never
 * passed: a name or an address typed there would go to the model. Pure.
 *
 * @param string $name    the screen's heading
 * @param array  $filters label => the value's label on the screen
 * @return string '' for no name
 */
function pg_panel_ask_view_line($name, $filters)
{
    $clean = function ($text) {
        $text = is_scalar($text) ? html_entity_decode(strip_tags((string) $text), ENT_QUOTES, 'UTF-8') : '';

        return trim((string) preg_replace('/[\s\x{00}-\x{1F}\x{7F}\x{2028}\x{2029}]+/u', ' ', $text));
    };

    $line = $clean($name);

    if ($line === '') {
        return '';
    }

    foreach ((is_array($filters) ? $filters : array()) as $label => $value) {
        $label = $clean($label);
        $value = $clean($value);

        if (($label !== '') && ($value !== '')) {
            $line .= ' · ' . $label . ': ' . $value;
        }
    }

    if (mb_strlen($line, 'UTF-8') > PG_PANEL_ASK_VIEW_MAX) {
        $line = rtrim(mb_substr($line, 0, PG_PANEL_ASK_VIEW_MAX - 1, 'UTF-8')) . '…';
    }

    return $line;
}

/**
 * A period's dates as the screen prints them, "1 Dec 2026 – 14 Dec 2026",
 * or one date when both are the same.
 *
 * @param string $from Y-m-d
 * @param string $to   Y-m-d
 * @return string
 */
function pg_panel_ask_view_dates($from, $to)
{
    $first = prepare_form_data_for_output((string) $from, 'date', false);

    return ((string) $from === (string) $to) ? $first : $first . ' – ' . prepare_form_data_for_output((string) $to, 'date', false);
}

/**
 * Names the list or report a screen shows, called before pg_page_shell()
 * prints the header: the top bar's button then carries the line
 * (pg_panel_ask_view_line()) and the screen's source. A screen not in
 * pg_panel_ask_view_screens() names nothing; a screen that names a record
 * (pg_panel_ask_subject()) names no view.
 *
 * @param string      $name    the screen's heading
 * @param array       $filters label => value label, '' for a filter left at "all"
 * @param string|null $screen  the screen's file, null for the running script
 * @return void
 */
function pg_panel_ask_view($name, $filters = array(), $screen = null)
{
    if ($screen === null) {
        $screen = basename((string) ($_SERVER['SCRIPT_FILENAME'] ?? ''));
    }

    $source = pg_panel_ask_view_screens()[$screen] ?? '';
    $line = pg_panel_ask_view_line($name, $filters);

    pg_panel_ask_view_named((($source !== '') && ($line !== '')) ? array('line' => $line, 'source' => $source) : null, true);
}

/**
 * The view this request's screen named, or null; with $set, it is replaced
 * by $view first.
 *
 * @param array|null $view line, source
 * @param bool       $set
 * @return array|null
 */
function pg_panel_ask_view_named($view = null, $set = false)
{
    static $named = null;

    if ($set) {
        $named = $view;
    }

    return $named;
}

/**
 * The button's attributes for what the screen named: its record, or else
 * its view, or ''. Pure but for what the screen named.
 *
 * @return string HTML
 */
function pg_panel_ask_screen_attributes()
{
    $pair = pg_panel_ask_subject_pair();

    if ($pair) {
        return pg_panel_ask_subject_attributes($pair);
    }

    $view = pg_panel_ask_view_named();

    if (!$view) {
        return '';
    }

    return ' data-pg-ask-view="' . h($view['line']) . '" data-pg-ask-source="' . h($view['source']) . '"';
}

/**
 * The person's API scopes (api_owner_scopes()): what read_report lets the
 * assistant read for them.
 *
 * @param array $user validate_user()
 * @return string[]
 */
function pg_panel_ask_owner_scopes($user)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/api_gate.php');
    pg_api_panel_require('scopes');

    return api_owner_scopes($user);
}

/**
 * Whether the ERP module runs, as read_report asks it.
 *
 * @return bool
 */
function pg_panel_ask_erp_on()
{
    return defined('ERP_ENABLED') && (ERP_ENABLED == true);
}

/**
 * What the drawer shows of a list or report screen, or null when it shows
 * nothing: a list of a kind the person may tag (ws_ref_types()), a report
 * read_report would read for them (its scope among theirs, an ERP report only
 * while the ERP runs). The line is the button's; this is the chip's words.
 * Pure.
 *
 * @param string   $source a value of pg_panel_ask_view_screens()
 * @param array    $types  ws_ref_types() of the asker
 * @param string[] $scopes api_owner_scopes() of the asker
 * @param bool     $erp    the ERP module runs
 * @return array|null text, icon, remove
 */
function pg_panel_ask_view_about($source, $types, $scopes, $erp)
{
    $source = pg_panel_ask_view_source_of($source);

    if ($source === '') {
        return null;
    }

    if (strpos($source, 'report:') !== 0) {
        if (empty($types[$source]['record'])) {
            return null;
        }

        return array('text' => lang('About: this list'), 'icon' => 'bi-list-ul', 'remove' => lang('Remove'));
    }

    if (!function_exists('ws_report_ai_catalogue')) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/report_ai.php');
    }

    $report = ws_report_ai_catalogue()[substr($source, 7)] ?? null;

    if (!$report || (!$erp && (strpos($report['route'], 'erp.') === 0)) || !in_array($report['scope'], (array) $scopes, true)) {
        return null;
    }

    return array('text' => lang('About: this report'), 'icon' => 'bi-bar-chart', 'remove' => lang('Remove'));
}
