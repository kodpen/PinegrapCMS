<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the channels: the team's conversations, with people, records
 * and tasks tagged in them. Everything on the screen is drawn by
 * assets/js/workspace.js; this page only opens the door and hands it its
 * settings.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

include('init.php');
$user = validate_user();

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');

// With the Workspace off the screen opens for direct messages only: a talk,
// ?direct=N or New direct message; a channel that is no direct message, a
// view or a tool asked by address gets the Workspace's sentence.
$viewer = ws_screen_gate($user, false, false, true);
$ws_talks_only = !ws_enabled();

if ($ws_talks_only) {
    $ws_talk_channel = isset($_GET['channel']) ? ws_channel((int) $_GET['channel']) : null;

    if (!ws_talks_address_allowed($_GET) || (isset($_GET['channel']) && !ws_channel_is_direct($ws_talk_channel))) {
        output_error(lang('The workspace is not switched on.'));
    }
}

// A mailbox kept in no channel has no place among the channels: an address
// that names its room leads to the E-mails screen (mail_room.php).
$ws_mail_room_url = ws_mail_room_redirect($viewer, $_GET, OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/');

if ($ws_mail_room_url !== '') {
    go($ws_mail_room_url);
}

// ?direct=N: the direct message with that person, found or made
// (direct.php), opened as its channel. The person card's Message, the
// palette's person and the chat's doors lead here.
if (isset($_GET['direct'])) {
    $ws_direct = ws_direct_open($viewer, (int) $_GET['direct']);

    if (!$ws_direct['ok']) {
        output_error(h($ws_direct['error']));
    }

    // A call asked from a person's card or People keeps its kind: the
    // conversation starts it once open (ws_call_address_kind()).
    $ws_direct_call = ws_call_address_kind($_GET);

    go(OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/workspace.php?channel=' . (int) $ws_direct['channel_id'] . (($ws_direct_call !== '') ? '&call=' . $ws_direct_call : ''));
}

// A team that has never used the workspace starts with one channel everybody
// is in, rather than an empty screen.
if (!$ws_talks_only) {
    ws_ensure_first_channel($viewer);
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/home.php');

// The heading of the view asked for; the script swaps it as the view changes.
$headings = ws_channels_screen_headings();
$heading = ((($_GET['view'] ?? '') === 'home') && empty($_GET['channel'])) ? $headings['home'] : $headings['channel'];

// With the Workspace off every view reads "Chat": the script swaps the
// heading to its view's entry when a talk opens.
if ($ws_talks_only) {
    $headings = ws_talks_headings($headings);
    $heading = $headings['channel'];
}

require_once(PG_FUNCTIONS_DIR . '/chat.php');

echo
pg_page_shell([
        'title' => $ws_talks_only ? lang('Chat') : lang('Workspace'),
        'extra classes' => 'workspace workspace_channels',
        'icon' => $ws_talks_only ? 'chat' : 'workspace',
        'heading' => $heading['heading'],
        'heading_description' => $heading['description'],
        'cancel' => false,
        'tour' => (!$ws_talks_only && function_exists('ws_tour_key')) ? ws_tour_key() : '',
        // Today is drawn in the new dashboard's cards (includes/workspace/home.php).
        'head' => ws_today_stylesheets(),
    ]) . '
<main id="content" class="container-fluid p-0">
    <div id="ws-root" class="ws-app">
        <div class="ws-skeleton ws-boot" role="status" aria-busy="true"><span class="visually-hidden">' . h(lang('Loading…')) . '</span>'
            . str_repeat('<div class="ws-skeleton-row" aria-hidden="true"><span class="ws-skeleton-dot"></span><span class="ws-skeleton-bar"></span></div>', 5) . '</div>
    </div>
</main>
' .
// The chat's rules, settings and script, ahead of the screen's: it mounts a
// talk where workspace.js asks (window.PGChat) and draws nothing itself.
pg_chat_frame_assets() . ws_screen_assets($viewer, 'channels', array(
    'open_channel' => (int) ($_GET['channel'] ?? 0),
    // A talk of the chat's in the channel view's place: ?chat=N, ?chat=ai
    // (staff's AI Chat) or ?chat_with=N (a new talk with an account outside
    // the team), while the chat is on.
    'chat_talk'    => ws_chat_talk_asked($_GET, pg_chat_enabled()),
    // A talk with an assistant, opened in the Assistant column beside the
    // screen: ?assistant=<tag>, the first assistant for an empty or unknown
    // tag; '' when the person may ask none (assistant_talk_side.php).
    'assistant_talk' => $ws_talks_only ? '' : ws_talk_side_asked($_GET, ws_talk_side_assistants($viewer)),
    'headings'     => $headings,
    'today_look'   => ws_today_look_for($user),
    // Back from connecting an account to an MCP server, or asked to offer it.
    'mcp'          => function_exists('ws_mcp_screen_config') ? ws_mcp_screen_config($viewer) : null,
)) .
output_footer();
