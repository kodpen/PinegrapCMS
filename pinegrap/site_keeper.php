<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The Site keeper's screen: its set-up in three steps, for administrators
 * alone (ws_site_keeper_may()). It opens from the row "Site keeper" of Site
 * Settings › Assistants and agents. What it draws is
 * includes/workspace/site_keeper_screen.php; it writes nothing itself, its
 * script asks the panel's ws_site_keeper_* actions.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

include('init.php');
$user = validate_user();

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_screen.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_asks.php');

$viewer = ws_screen_gate($user);

if (!ws_site_keeper_may($viewer)) {
    log_activity(lang('access denied to the workspace'), $_SESSION['sessionusername'] ?? '');
    output_error(lang('Only an administrator sets up or changes the Site keeper.') . ' <a href="javascript:history.go(-1)">' . h(lang('Go back')) . '</a>');
}

echo pg_page_shell(array(
    'title'               => lang('Site keeper'),
    'extra classes'       => 'workspace workspace_site_keeper',
    'icon'                => 'workspace',
    'heading'             => lang('Site keeper'),
    'heading_description' => lang('One assistant for the site\'s daily work'),
    'cancel'              => false,
)) . '
<main id="content" class="container-fluid p-0">
    <div class="ws-shell">
        <div class="ws-shell-main">
            ' . (isset($_GET['keeper_seen']) ? ws_keeper_seen_opened_html($viewer, $_GET['keeper_seen']) : '') . ws_keeper_screen_html($viewer, isset($_GET['step']) && is_string($_GET['step']) ? $_GET['step'] : '', isset($_GET['run']) && is_string($_GET['run']) ? (int) $_GET['run'] : 0) . '
        </div>
    </div>
</main>
' . pg_js_bundle_tags('assets/js/site_keeper.min.js') .
output_footer();
