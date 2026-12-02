<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Chat: the panel's own page for conversations. The list of conversations
 * (direct messages with other panel accounts, the site's visitors) on one
 * side and the open conversation on the other, drawn by
 * assets/js/chat_backend.src.js from pg_chat_render_page() in chat.php.
 * The main menu's "Chat" row opens it; ?with=N starts or opens the talk
 * with account N, ?chat=N opens conversation N.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

include('init.php');
$user = validate_user();

require_once(dirname(__FILE__) . '/chat.php');

if (!pg_chat_enabled()) {
    output_error(lang('Chat is not available right now.'));
}

// ?with=N for a person of the team opens their direct message in the
// Workspace while it is on (pg_chat_direct_url()).
$pg_chat_direct = pg_chat_direct_url((int) ($_GET['with'] ?? 0));

if ($pg_chat_direct !== '') {
    go($pg_chat_direct);
}

// A person of the team answers the chat in the Workspace's frame: the list
// under "Site visitors", the talk at workspace.php?chat=N. The page stays
// for an account outside the team.
if (pg_chat_viewer_mount($user) === 'frame') {
    go(pg_chat_frame_url(OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/workspace.php', $_GET));
}

echo
pg_page_shell([
        'title' => lang('Chat'),
        'extra classes' => 'pg-chat-screen',
        'icon' => 'chat',
        'heading' => lang('Chat'),
        'cancel' => false,
    ]) . '
<main id="content" class="container-fluid p-0">
    ' . pg_chat_render_page() . '
</main>
' .
output_footer();
