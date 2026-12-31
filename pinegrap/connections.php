<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Connections: every outside service the site works with, from the
 * registry (pg_connections_registry()), in groups with its state read from
 * what is stored, what needs attention on top, and a link to the one place
 * of each one's settings (includes/fn/connections_screen.php). The account
 * providers (Google, Microsoft, ...) keep here the application each knows
 * the site by and the buttons that connect, check and end their accounts
 * (includes/fn/connect.php).
 *
 * The reverse direction - outside applications that connected to this site -
 * is Application Access (api_settings.php) and each person's Connected
 * applications (connected_apps.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

include('init.php');
include_once('liveform.class.php');

if (pg_post_body_discarded()) {
	output_error(lang('The request was too large for this server and arrived empty.'), 413);
}

$user = validate_user();
validate_area_access($user, 'manager');

if (!pg_connect_schema_ready()) {
	output_error(lang('The database has not been upgraded yet. Run the software update first.'));
}

$liveform = new liveform('connections');

$screen_url = URL_SCHEME . HOSTNAME_SETTING . PATH . SOFTWARE_DIRECTORY . '/connections.php';

// Where a write on a service's page goes: back to that page, keeping the
// Site Settings card that led there, marked saved when it went through and
// took nothing away (pg_connections_back_after_write()).
function connections_after_write($location) {

	// The write's action, as the writes below read it.
	global $liveform, $action, $ws_action, $connections_session, $connections_lock;

	require_once(PG_FUNCTIONS_DIR . '/includes/fn/connections_screen.php');

	$back = pg_connections_back_after_write($location, isset($_POST['connections_from']) ? $_POST['connections_from'] : '',
		(is_string($ws_action) && ($ws_action !== '')) ? $ws_action : (string) $action, (bool) $liveform->check_form_errors());

	// A write that asked a service let the session go; its messages are
	// stored before the redirect.
	if ($connections_session !== null) {
		require_once(PG_FUNCTIONS_DIR . '/includes/fn/session_release.php');
		pg_session_settle($connections_session);
	}

	if (!empty($connections_lock)) {
		db("SELECT RELEASE_LOCK('" . e($connections_lock) . "')");
	}

	return $back;

}

// Before a write asks a service: one change of a connection at a time, and
// the browser's other requests do not wait for the answer. False, with the
// message left, while another request changes the same connection; $label ''
// takes no lock. connections_after_write() ends both.
function connections_ask($connection, $label) {

	global $liveform, $connections_session, $connections_lock;

	if ($label !== '') {

		$lock = 'pg_connections_' . md5(DB_DATABASE . '@' . DB_HOST . '|' . $connection);

		if ((int) db_value("SELECT GET_LOCK('" . e($lock) . "', 0)") !== 1) {
			$liveform->add_error(h(lang(array('string' => 'The {var:1} connection is being changed right now. Look again in a moment.', 'vars' => $label))));
			return false;
		}

		$connections_lock = $lock;

	}

	require_once(PG_FUNCTIONS_DIR . '/includes/fn/session_release.php');
	$connections_session = pg_session_release();

	return true;

}

// Work of a page being drawn that asks a service: the session is let go
// meanwhile and open again for the rest of the page.
function connections_drawn($work) {

	require_once(PG_FUNCTIONS_DIR . '/includes/fn/session_release.php');

	$session = pg_session_release();
	$answer = $work();

	pg_session_settle($session);
	pg_session_reopen($session);

	return $answer;

}

// A provider that only signs people in (accounts => false: Apple) has no
// account for the site to connect; its application is set up with the
// sign-in settings instead.
$providers = array_filter(pg_connect_providers(), function ($provider) {
	return !(isset($provider['accounts']) && ($provider['accounts'] === false));
});

// A marketplace's provider keeps the gate of System tools › Marketplaces,
// an accounting one (Xero, QuickBooks, Paraşüt) that of Site Settings ›
// Accounting (pg_connections_provider_place()): without it, its row,
// drawer, search hit, counts and attention line are left out, and its
// writes are refused.
require_once(PG_FUNCTIONS_DIR . '/includes/fn/connections_screen.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/drawing_3d_page.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/parasut.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/github_links.php');

$provider_categories = pg_connections_provider_categories($user);

$providers = pg_connections_screen_providers_for($providers, pg_connections_user_tools($user), ((int) $user['role'] <= 2), $provider_categories);

// Asks the provider whether one of the site's accounts still works, and says so.
function connections_check_account($account, $liveform) {

	$check = pg_connect_check($account);

	if ($check['ok']) {

		$liveform->add_notice(lang(array('string' => '{var:1} works.', 'vars' => h($account['label']))));

	} else {

		$liveform->add_error(lang(array('string' => '{var:1} does not work: {var:2}', 'vars' => array(h($account['label']), connections_error_html($check['error'], $account['provider'])))));

	}

}

// An error text as the screen shows it: Google's answer for an API the
// project has not turned on reads as a plain sentence with the API's enable
// page, and Google refusing the application's client ID or secret as the
// place on Google's page to correct them; Google's own words are kept under
// Details. $provider_key is the account's provider: only Google's errors
// are read so.
function connections_error_html($text, $provider_key = '') {

	$text = pg_connect_error_text($text);

	$disabled = pg_google_cloud_api_disabled($text);

	if ($disabled !== null) {
		return h(lang(array('string' => 'The {var:1} is not turned on in your Google Cloud project.', 'vars' => $disabled['name']))) . '
		<a href="' . h($disabled['url']) . '" target="_blank" rel="noopener noreferrer">' . h(lang('Turn it on')) . ' <i class="bi bi-box-arrow-up-right" aria-hidden="true"></i></a>
		' . connections_error_details($text);
	}

	if ($provider_key === 'google') {

		$app = pg_connect_app('google');
		$refused = pg_google_cloud_client_refused($text, is_array($app) ? $app['source'] : 'connect');

		if ($refused !== null) {
			return h($refused['text']) . '
		<a href="' . h($refused['url']) . '">' . h(lang('Correct them')) . '</a>
		' . connections_error_details($text);
		}

	}

	return h($text);

}

// A provider's own words under a Details disclosure.
function connections_error_details($text) {

	return '<details class="mt-2"><summary>' . h(lang('Details')) . '</summary><div class="text-break">' . h($text) . '</div></details>';

}

// The Workspace's view of the user, for the GitHub repository links, whose
// gate is the Workspace settings right; null when the Workspace is off.
function connections_workspace_viewer($user) {

	if (!(defined('WORKSPACE_ENABLED') && WORKSPACE_ENABLED && is_file(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php'))) {
		return null;
	}

	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');

	return (function_exists('ws_ready') && ws_ready()) ? ws_viewer($user) : null;

}

// May the user change an AI provider's connection? Its key came from the
// assistants' card, so it keeps that card's gate: the Assistants and agents
// category of Site Settings and the Workspace's administrator, who alone
// changes the assistants.
function connections_ai_may_manage($user) {

	if (!defined('PG_SETTINGS_MENU')) {
		define('PG_SETTINGS_MENU', true);
	}

	require_once(PG_FUNCTIONS_DIR . '/includes/settings/registry.php');

	$categories = pg_settings_categories_for($user, null, pg_settings_categories());

	if (!isset($categories[pg_ai_connection_category()])) {
		return false;
	}

	$viewer = connections_workspace_viewer($user);

	return is_array($viewer) && ((int) $viewer['role'] === 0) && function_exists('ws_model_providers');

}

// May the user change the Sign in with Google or Apple application, or a
// CAPTCHA provider's keys? They came from the Accounts and sign-in cards,
// so they keep that category's gate.
function connections_signin_may_manage($user) {

	if (!defined('PG_SETTINGS_MENU')) {
		define('PG_SETTINGS_MENU', true);
	}

	require_once(PG_FUNCTIONS_DIR . '/includes/settings/registry.php');

	return pg_settings_may_open('security', $user);

}

// May the user change the IndexNow key? It came from Site Settings › SEO,
// so it keeps that category's gate.
function connections_seo_may_manage($user) {

	if (!defined('PG_SETTINGS_MENU')) {
		define('PG_SETTINGS_MENU', true);
	}

	require_once(PG_FUNCTIONS_DIR . '/includes/settings/registry.php');

	return pg_settings_may_open('seo', $user);

}

// May the user change the Google Cloud Translation key? It came from Site
// Settings › Languages and Translation, so it keeps that category's gate.
function connections_languages_may_manage($user) {

	if (!defined('PG_SETTINGS_MENU')) {
		define('PG_SETTINGS_MENU', true);
	}

	require_once(PG_FUNCTIONS_DIR . '/includes/settings/registry.php');

	return pg_settings_may_open('languages', $user);

}

// May the user change the WhatsApp, İYS or an SMS provider's account? They
// came from Site Settings › Communication, so they keep that category's
// gate.
function connections_contact_may_manage($user) {

	if (!defined('PG_SETTINGS_MENU')) {
		define('PG_SETTINGS_MENU', true);
	}

	require_once(PG_FUNCTIONS_DIR . '/includes/settings/registry.php');

	return pg_settings_may_open('contact', $user);

}

// May the user change a card gateway's keys? They came from the Payment
// Methods card of Site Settings › Ecommerce, so they keep that category's
// gate.
function connections_commerce_may_manage($user) {

	if (!defined('PG_SETTINGS_MENU')) {
		define('PG_SETTINGS_MENU', true);
	}

	require_once(PG_FUNCTIONS_DIR . '/includes/settings/registry.php');

	return pg_settings_may_open('commerce', $user);

}

// May the user change Mailchimp's key, list and sync? They came from Site
// Settings › E-mail › Sending, so they keep that tab's gate.
function connections_mail_sending_may_manage($user) {

	if (!defined('PG_SETTINGS_MENU')) {
		define('PG_SETTINGS_MENU', true);
	}

	require_once(PG_FUNCTIONS_DIR . '/includes/settings/registry.php');

	return pg_settings_may_open('mail_sending', $user);

}

// May the user connect an account for mailboxes on Google's or Microsoft's
// page? The action came from Site Settings › Mailboxes, so it keeps that
// category's gate.
function connections_mailboxes_may_manage($user) {

	if (!defined('PG_SETTINGS_MENU')) {
		define('PG_SETTINGS_MENU', true);
	}

	require_once(PG_FUNCTIONS_DIR . '/includes/settings/registry.php');

	return pg_settings_may_open('mailboxes', $user);

}

// May the user connect accounts for backups? The Backups card is in Site
// Settings › Updates and maintenance.
function connections_maintenance_may_manage($user) {

	if (!defined('PG_SETTINGS_MENU')) {
		define('PG_SETTINGS_MENU', true);
	}

	require_once(PG_FUNCTIONS_DIR . '/includes/settings/registry.php');

	return pg_settings_may_open('maintenance', $user);

}

// What the viewer may open of a service's page: the gates of the cards
// pg_connections_screen_page_cards() draws, each the gate of the place the
// card came from. $app_provider is pg_connections_screen_app_here()'s
// answer; $ws_viewer the Workspace viewer, read for GitHub's page only.
function connections_page_can($page_id, $user, $is_manager, $app_provider, $ws_viewer) {

	if (is_array($ws_viewer)) {
		require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
	}

	return array(
		'manager'      => $is_manager,
		'repositories' => is_array($ws_viewer) && ws_github_links_ready() && ws_github_links_can_manage($ws_viewer),
		'ai'           => isset(pg_ai_connection_services()[$page_id]) && connections_ai_may_manage($user),
		'seo'          => ($page_id === 'indexnow') && connections_seo_may_manage($user),
		'privacy'      => ($page_id === 'google_analytics') && connections_privacy_may_manage($user),
		'languages'    => ($page_id === 'google_translate') && connections_languages_may_manage($user),
		'contact'      => in_array($page_id, array('whatsapp', 'iys', 'netgsm', 'iletimerkezi', 'twilio'), true) && connections_contact_may_manage($user),
		'mail_sending' => ($page_id === 'mailchimp') && connections_mail_sending_may_manage($user),
		'signin'       => (($page_id === 'signin_apple') && connections_signin_may_manage($user)),
		'security'     => in_array($page_id, array('turnstile', 'hcaptcha'), true) && connections_signin_may_manage($user),
		'commerce'     => in_array($page_id, pg_connections_screen_commerce_pages(), true) && connections_commerce_may_manage($user),
		'accounting'   => in_array($page_id, pg_connections_screen_accounting_pages(), true) && connections_accounting_may_manage($user),
		'xero'         => ($page_id === 'xero') && connections_accounting_may_manage($user),
		'quickbooks'   => ($page_id === 'quickbooks') && connections_accounting_may_manage($user),
		'integrations' => ($page_id === 'google_reviews') && connections_integrations_may_manage($user),
		'maintenance'  => (pg_backup_cloud_type_of_service($page_id) !== '') && connections_maintenance_may_manage($user),
		'chat_notify'  => in_array($page_id, array('slack', 'teams', 'telegram'), true) && connections_chat_notify_may_manage($user),
		'claude'       => ($page_id === 'claude') && connections_claude_may_manage($user),
		'mcp'          => (pg_connections_screen_mcp_connector($page_id) !== '') && connections_mcp_may_manage($user),
		'figma'        => ($page_id === 'figma') && $is_manager,
		'unsplash'     => ($page_id === 'unsplash') && $is_manager,
		'cloudflare'   => ($page_id === 'cloudflare') && ((int) $user['role'] === 0) && !pg_cloudflare_closed(),
		'app'          => ($app_provider !== ''),
	);

}

// Does the list's row of a service open its card instead of its page? The
// page would show the viewer only its state (pg_connections_screen_opens_card()).
function connections_list_opens_card($id, $row, $registry, $user, $is_manager, $provider_apps, $ai_services) {

	if (!isset($registry[$id]) || !isset($row['url'])) {
		return false;
	}

	$here = pg_connections_screen_page_here($id, array_merge(array_keys($ai_services), pg_ad_conversion_services()));

	if ($here) {
		return false;
	}

	$apps_ready = array();

	foreach ($provider_apps as $app_provider => $app) {
		$apps_ready[$app_provider] = pg_connect_app_ready($app);
	}

	$app_provider = pg_connections_screen_app_here($id, $registry[$id], $apps_ready, $is_manager);
	$ws_viewer = ($id === 'github') ? connections_workspace_viewer($user) : null;
	$cards = pg_connections_screen_page_cards($id, connections_page_can($id, $user, $is_manager, $app_provider, $ws_viewer));

	return pg_connections_screen_opens_card($id, $cards, false, $row['url']);

}

// May the user change Google Analytics' tag and figures? They came from
// Site Settings › Visitors and privacy, so they keep that category's gate.
function connections_privacy_may_manage($user) {

	if (!defined('PG_SETTINGS_MENU')) {
		define('PG_SETTINGS_MENU', true);
	}

	require_once(PG_FUNCTIONS_DIR . '/includes/settings/registry.php');

	return pg_settings_may_open('privacy', $user);

}

// connections_accounting_may_manage() lives in
// includes/fn/connections_screen.php: connect.php asks it too.

// May the user change Google reviews' key and Place ID? They came from Site
// Settings › Integrations, so they keep that category's gate.
function connections_integrations_may_manage($user) {

	if (!defined('PG_SETTINGS_MENU')) {
		define('PG_SETTINGS_MENU', true);
	}

	require_once(PG_FUNCTIONS_DIR . '/includes/settings/registry.php');

	return pg_settings_may_open('api', $user);

}

// May the user change Claude's routine address and token? They came from
// Claude's row in Site Settings › Assistants and agents, so they keep its
// gate: that category and the Workspace's administrator, who alone connects
// Claude.
function connections_claude_may_manage($user) {

	if (!defined('PG_SETTINGS_MENU')) {
		define('PG_SETTINGS_MENU', true);
	}

	require_once(PG_FUNCTIONS_DIR . '/includes/settings/registry.php');

	if (!pg_settings_may_open('workspace_assistants', $user)) {
		return false;
	}

	$viewer = connections_workspace_viewer($user);

	return is_array($viewer) && ((int) $viewer['role'] === 0) && function_exists('ws_claude_schema_ready') && ws_claude_schema_ready();

}

// May the user change a ready-made MCP connector's server, its address and
// sign-in? They came from the MCP servers row of Site Settings › Assistants
// and agents, so they keep its gate: that category and the Workspace's
// administrator, who alone adds and changes the servers.
function connections_mcp_may_manage($user) {

	if (!defined('PG_SETTINGS_MENU')) {
		define('PG_SETTINGS_MENU', true);
	}

	require_once(PG_FUNCTIONS_DIR . '/includes/settings/registry.php');

	if (!pg_settings_may_open('workspace_assistants', $user)) {
		return false;
	}

	$viewer = connections_workspace_viewer($user);

	return is_array($viewer) && ((int) $viewer['role'] === 0) && function_exists('ws_mcp_ready') && ws_mcp_ready();

}

// May the user change Slack's, Teams' and Telegram's targets? They came
// from the Chat notifications card of Site Settings › Updates and
// maintenance, so they keep that category's gate.
function connections_chat_notify_may_manage($user) {

	if (!defined('PG_SETTINGS_MENU')) {
		define('PG_SETTINGS_MENU', true);
	}

	require_once(PG_FUNCTIONS_DIR . '/includes/settings/registry.php');

	return pg_settings_may_open('maintenance', $user);

}

/* ---------------------------------------------------------------------------
   Writes
   --------------------------------------------------------------------------- */

if ($_POST) {

	validate_token_field();

	// The session as pg_session_release() wrote it, once a write let it go.
	$connections_session = null;

	// Each of these carries one value; one sent as a list counts as not given,
	// where a cast would log "Array to string conversion" or open connection 1.
	pg_request_single_values(array('connections_action', 'connection_id', 'provider'));

	$action = isset($_POST['connections_action']) ? (string) $_POST['connections_action'] : '';

	// A GitHub repository link saved or removed on GitHub's page, under the
	// gate of the card it came from.
	$ws_action = (isset($_POST['ws_action']) && is_string($_POST['ws_action'])) ? $_POST['ws_action'] : '';

	if (in_array($ws_action, array('github_link_save', 'github_link_remove'), true)) {

		$ws_viewer = connections_workspace_viewer($user);

		if (is_array($ws_viewer)) {
			require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
		}

		if (is_array($ws_viewer) && ws_github_links_ready() && ws_github_links_can_manage($ws_viewer)) {
			ws_github_links_settings_post($ws_viewer, $ws_action, $liveform);
		}

		header('Location: ' . connections_after_write($screen_url . '?service=github#connections-repositories'));
		exit();

	}

	// A ready-made MCP connector's server added, its address and sign-in
	// saved, or the site's sign-in to it started or ended on the
	// connector's page, whose address (the form's action) names it. The
	// server's tools stay on the MCP servers row of Site Settings.
	if (in_array($ws_action, array('mcp_save', 'mcp_catalogue_add', 'mcp_connect', 'mcp_disconnect'), true)) {

		require_once(PG_FUNCTIONS_DIR . '/includes/fn/connections_screen.php');

		$mcp_page = (isset($_GET['service']) && (pg_connections_screen_mcp_connector($_GET['service']) !== '')) ? (string) $_GET['service'] : '';

		if (($mcp_page !== '') && connections_mcp_may_manage($user)) {
			// A sign-in leaves for the service at once and comes back here, with
			// the card that led here; its return carries no saved= mark, as
			// mcp_connected= says how the sign-in went.
			ws_mcp_settings_place(array('return' => pg_connections_back_after_write(pg_connections_screen_page_url($mcp_page),
				isset($_POST['connections_from']) ? $_POST['connections_from'] : '', 'mcp_disconnect', true), 'anchor' => '#connections-details', 'hold' => false));
			ws_mcp_settings_post(connections_workspace_viewer($user), $ws_action, $liveform);
		}

		header('Location: ' . connections_after_write($screen_url . (($mcp_page !== '') ? '?service=' . $mcp_page . '#connections-details' : '')));
		exit();

	}

	// An AI provider's connection: its key saved, tried or removed, or an
	// assistant's own key given up for it.
	if (in_array($action, array('ai_save', 'ai_remove', 'ai_use_connection'), true)) {

		$ai_service = (isset($_POST['connections_return']) && is_string($_POST['connections_return'])) ? $_POST['connections_return'] : '';
		$ai_services = pg_ai_connection_services();

		if (isset($ai_services[$ai_service]) && connections_ai_may_manage($user)) {

			$ai_provider = $ai_services[$ai_service];
			$ai_name = ws_model_provider_name($ai_provider);

			if ($action === 'ai_save') {

				$ai_key = (isset($_POST['ai_key']) && is_string($_POST['ai_key'])) ? pg_ai_connection_key_clean($_POST['ai_key']) : '';
				$ai_saved = false;

				if (($ai_key === '') && !pg_ai_connection_ready($ai_provider)) {
					$liveform->add_error(lang('Paste the service\'s API key.'));
				} elseif (($ai_key !== '') && !pg_ai_connection_key_shape_ok($ai_key)) {
					$liveform->add_error(lang('The key is 8 to 512 characters without spaces.'));
				} elseif (($ai_key !== '') && !pg_ai_connection_save($ai_provider, $ai_name, $ai_key)) {
					$liveform->add_error(lang('This site has no encryption key, so it cannot keep the key.'));
				} else {
					$ai_saved = true;

					if ($ai_key !== '') {
						ws_model_connection_put_right($ai_provider);
						$liveform->add_notice(lang(array('string' => 'The {var:1} key was saved.', 'vars' => $ai_name)));
						log_activity(lang(array('string' => 'changed the {var:1} connection', 'vars' => $ai_name)), $_SESSION['sessionusername']);
					}
				}

				// Save and try: the key just saved, or the stored one, is
				// shown to the provider.
				if ($ai_saved && !empty($_POST['submit_try'])) {

					$ai_try = pg_ai_connection_try($ai_provider, pg_ai_connection_key($ai_provider));

					if ($ai_try['ok'] === false) {
						$liveform->add_error(h($ai_try['message']));
					} else {
						$liveform->add_notice(h($ai_try['message']));
					}

				}

			} elseif ($action === 'ai_remove') {

				pg_ai_connection_remove($ai_provider);

				$liveform->add_notice(lang(array('string' => '{var:1} was disconnected.', 'vars' => h($ai_name))));
				log_activity(lang(array('string' => 'removed the {var:1} connection', 'vars' => $ai_name)), $_SESSION['sessionusername']);

			} elseif ((($_POST['connection_id'] ?? '') === 'voice') && ($ai_provider === 'openai') && function_exists('ws_voice_schema_ready') && ws_voice_schema_ready()) {

				// Voice message transcripts give up their own key for OpenAI's.
				if (pg_ai_connection_ready('openai') && (ws_voice_config(true)['service'] === 'openai')) {

					pg_config_text_save('ws_voice_key', '');

					$liveform->add_notice(lang(array('string' => '{var:1} uses the connection\'s key now.', 'vars' => h(lang('Voice message transcripts')))));
					log_activity(lang(array('string' => 'set the voice message transcripts to use the {var:1} connection', 'vars' => $ai_name)), $_SESSION['sessionusername']);

				}

			} else {

				$ai_agent = ws_model_agent_row(isset($_POST['connection_id']) ? (int) $_POST['connection_id'] : 0);

				if (is_array($ai_agent) && ((string) $ai_agent['provider'] === $ai_provider) && pg_ai_connection_ready($ai_provider)) {

					db("UPDATE ws_agents SET key_sealed = NULL, door_failures = 0, door_error = '', updated_at = UNIX_TIMESTAMP() WHERE id = '" . (int) $ai_agent['id'] . "' AND kind = 'model'");

					$liveform->add_notice(lang(array('string' => '{var:1} uses the connection\'s key now.', 'vars' => h($ai_agent['name']))));
					log_activity(lang(array('string' => 'set the assistant {var:1} to use the {var:2} connection', 'vars' => array($ai_agent['name'], $ai_name))), $_SESSION['sessionusername']);

				}

			}

		}

	}

	// The IndexNow key, saved, generated or removed on IndexNow's page under
	// the gate of the SEO card it came from; the write returns to the page.
	if (in_array($action, array('indexnow_save', 'indexnow_remove'), true) && connections_seo_may_manage($user)) {

		if ($action === 'indexnow_remove') {

			pg_indexnow_key_save('');

			$liveform->add_notice(lang(array('string' => '{var:1} was disconnected.', 'vars' => 'IndexNow')));
			log_activity(lang(array('string' => 'removed the {var:1} connection', 'vars' => 'IndexNow')), $_SESSION['sessionusername']);

		} else {

			$indexnow_key = !empty($_POST['submit_generate'])
				? pg_indexnow_key_new()
				: ((isset($_POST['indexnow_key']) && is_string($_POST['indexnow_key'])) ? trim($_POST['indexnow_key']) : '');

			if ($indexnow_key === '') {
				$liveform->add_error(lang('Type a key, or generate one.'));
			} elseif (!pg_indexnow_key_save($indexnow_key)) {
				$liveform->add_error(lang('The IndexNow key must be 8 to 128 characters long and may only contain letters, digits and dashes.'));
			} else {
				$liveform->add_notice(lang(array('string' => 'The {var:1} key was saved.', 'vars' => 'IndexNow')));
				log_activity(lang(array('string' => 'changed the {var:1} connection', 'vars' => 'IndexNow')), $_SESSION['sessionusername']);

				// Save and try: the key file search engines read is checked
				// where the site serves its files.
				if (!empty($_POST['submit_try'])) {

					if (pg_indexnow_key_file_ok($indexnow_key)) {
						$liveform->add_notice(lang('The key file search engines check is in place.'));
					} else {
						$liveform->add_error(lang('The key was saved, but its key file could not be written to the files directory.'));
					}

				}
			}

		}

	}

	// Meta Conversions API's pixel, sealed token, events and boxes, saved,
	// tried or removed on its page under the gate of Visitors and privacy.
	if (in_array($action, array('meta_capi_save', 'meta_capi_remove'), true) && connections_privacy_may_manage($user)) {
		pg_ad_conversion_meta_post_page($action, $_POST, $liveform);
	}

	// TikTok Events API's pixel code, sealed token, events and boxes, saved,
	// tried or removed on its page under the gate of Visitors and privacy.
	if (in_array($action, array('tiktok_events_save', 'tiktok_events_remove'), true) && connections_privacy_may_manage($user)) {
		pg_ad_conversion_tiktok_post_page($action, $_POST, $liveform);
	}

	// GA4 Measurement Protocol's sealed API secret, events and boxes, saved,
	// tried or removed on its page under the gate of Visitors and privacy.
	if (in_array($action, array('ga4_mp_save', 'ga4_mp_remove'), true) && connections_privacy_may_manage($user)) {
		pg_ad_conversion_ga4_post_page($action, $_POST, $liveform);
	}

	// The Google Cloud Translation key, saved or removed on its page under the
	// gate of the Translation Engines card it came from; the write returns to
	// the page. The key is sealed and never drawn back.
	if (in_array($action, array('translate_save', 'translate_remove'), true) && connections_languages_may_manage($user)) {

		require_once(PG_FUNCTIONS_DIR . '/includes/fn/translate.php');
		pg_tr_load();

		if ($action === 'translate_remove') {

			pg_tr_google_key_store('');

			$liveform->add_notice(lang(array('string' => '{var:1} was disconnected.', 'vars' => 'Google Cloud Translation')));
			log_activity(lang(array('string' => 'removed the {var:1} connection', 'vars' => 'Google Cloud Translation')), $_SESSION['sessionusername']);

		} else {

			$translate_key = (isset($_POST['translation_google_key']) && is_string($_POST['translation_google_key'])) ? trim($_POST['translation_google_key']) : '';
			$translate_stored = (defined('TRANSLATION_GOOGLE_KEY_ENC') && (TRANSLATION_GOOGLE_KEY_ENC !== ''));

			if (($translate_key === '') && !$translate_stored) {
				$liveform->add_error(lang('Type the API key.'));
			} elseif (($translate_key !== '') && !pg_tr_google_key_valid($translate_key)) {
				$liveform->add_error(lang('The API key may only contain letters, digits, dashes and underscores, up to 200 characters.'));
			} else {

				if ($translate_key !== '') {
					pg_tr_google_key_store($translate_key);
					$liveform->add_notice(lang(array('string' => 'The {var:1} key was saved.', 'vars' => 'Google Cloud Translation')));
					log_activity(lang(array('string' => 'changed the {var:1} connection', 'vars' => 'Google Cloud Translation')), $_SESSION['sessionusername']);
				}

				// Save and try: one short text goes to Google with the key
				// just typed, or the stored one when the field was left empty.
				if (!empty($_POST['submit_try'])) {

					require_once(PG_FUNCTIONS_DIR . '/includes/api/outbound/http.php');

					$translate_try = pg_tr_google_request(array('try' => 'Hello'), 'en', 'tr', ($translate_key !== '') ? $translate_key : pg_tr_google_key());

					if ($translate_try['ok']) {
						$liveform->add_notice(lang(array('string' => '{var:1} answered.', 'vars' => 'Google Cloud Translation')));
					} else {
						// Google's own words, escaped whole.
						$liveform->add_error(h((string) $translate_try['error']));
					}

				}

			}

		}

	}

	// Figma's personal access token, saved, tried or removed on its page by a
	// manager. "Save and try" asks Figma whose token it is before anything is
	// stored, so a refused token is never kept; the token is sealed and in no
	// message or log.
	if (in_array($action, array('figma_save', 'figma_remove'), true) && ((int) $user['role'] <= 2)) {

		require_once(PG_FUNCTIONS_DIR . '/includes/fn/figma.php');

		if ($action === 'figma_remove') {

			pg_figma_connection_remove();

			$liveform->add_notice(lang(array('string' => '{var:1} was disconnected.', 'vars' => 'Figma')));
			log_activity(lang(array('string' => 'removed the {var:1} connection', 'vars' => 'Figma')), $_SESSION['sessionusername']);

		} else {

			$figma_typed = (isset($_POST['figma_token']) && is_string($_POST['figma_token'])) ? trim($_POST['figma_token']) : '';
			$figma_stored = pg_figma_connection();
			$figma_token = ($figma_typed !== '') ? $figma_typed : ($figma_stored ? $figma_stored['token'] : '');

			if ($figma_token === '') {
				$liveform->mark_error('figma_token', h(lang('Paste the personal access token.')));
			} elseif (!pg_figma_token_valid($figma_token)) {
				$liveform->mark_error('figma_token', h(lang('Figma refused this token. Check that it was copied whole and has not expired.')));
			} elseif (!empty($_POST['submit_try'])) {

				$figma_try = pg_figma_try_token($figma_token);

				if ($figma_try['ok']) {
					pg_figma_connection_store(array('token' => $figma_token, 'name' => $figma_try['name'], 'state' => 'ok', 'tried' => time()));
					$liveform->add_notice(lang(array('string' => '{var:1} answered.', 'vars' => 'Figma')));
					log_activity(lang(array('string' => 'changed the {var:1} connection', 'vars' => 'Figma')), $_SESSION['sessionusername']);
				} elseif ($figma_try['error']['kind'] === 'token') {
					$liveform->mark_error('figma_token', h(lang('Figma refused this token. Check that it was copied whole and has not expired.')));
				} else {
					$liveform->mark_error('figma_token', h(lang('Figma did not answer. The token was not saved; try again.')));
				}

			} elseif ($figma_typed !== '') {
				pg_figma_connection_store(array('token' => $figma_typed, 'name' => '', 'state' => 'untried', 'tried' => 0));
				$liveform->add_notice(lang(array('string' => 'The {var:1} token was saved.', 'vars' => 'Figma')));
				log_activity(lang(array('string' => 'changed the {var:1} connection', 'vars' => 'Figma')), $_SESSION['sessionusername']);
			}

		}

	}

	// Unsplash's access key, saved or removed on its page by a manager. The
	// key is Unsplash's public client id, stored readable; it is in no
	// message or log. A demonstration site takes none.
	if (in_array($action, array('unsplash_save', 'unsplash_remove'), true) && ((int) $user['role'] <= 2)) {

		$unsplash_refusal = pg_unsplash_settings_refusal();

		if ($unsplash_refusal !== '') {

			$liveform->add_error(h($unsplash_refusal));

		} elseif ($action === 'unsplash_remove') {

			pg_unsplash_key_remove();

			$liveform->add_notice(lang(array('string' => '{var:1} was disconnected.', 'vars' => 'Unsplash')));
			log_activity(lang(array('string' => 'removed the {var:1} connection', 'vars' => 'Unsplash')), $_SESSION['sessionusername']);

		} else {

			$unsplash_typed = isset($_POST['unsplash_key']) ? $_POST['unsplash_key'] : '';
			$unsplash_key = pg_unsplash_key_clean($unsplash_typed);

			if (!is_string($unsplash_typed) || (trim($unsplash_typed) === '')) {
				$liveform->mark_error('unsplash_key', h(lang('Paste the access key.')));
			} elseif ($unsplash_key === '') {
				// The refused key stays in the box to be corrected.
				$liveform->assign_field_value('unsplash_key', trim($unsplash_typed));
				$liveform->mark_error('unsplash_key', h(lang('This is not an Unsplash access key: it is letters, digits, "-" and "_", with no spaces.')));
			} elseif (!pg_unsplash_key_save($unsplash_key, (int) $user['id'])) {
				$liveform->add_error(h(lang('The access key could not be saved.')));
			} else {
				$liveform->add_notice(lang(array('string' => 'The {var:1} key was saved.', 'vars' => 'Unsplash')));
				log_activity(lang(array('string' => 'changed the {var:1} connection', 'vars' => 'Unsplash')), $_SESSION['sessionusername']);
			}

		}

	}

	// 3D drawings: the open page asks whether the licence includes them and
	// what is used today ("Check again" whatever is kept), and gets its cards
	// anew. The session is let go first, as the address may be slow.
	if (($action === 'drawing_3d_ask') && pg_drawing_3d_page_may_open($user)) {

		session_write_close();
		pg_drawing_3d_status(!empty($_POST['again']) ? 0 : PG_DRAWING_3D_PAGE_AGE);

		header('Content-Type: application/json; charset=utf-8');
		header('Cache-Control: no-store');
		echo json_encode(pg_drawing_3d_page_parts());
		exit();

	}

	if (($action === 'drawing_3d_switch') && pg_drawing_3d_page_may_open($user)) {

		$drawing_3d_on = !empty($_POST['on']);

		if (!pg_drawing_3d_switch($drawing_3d_on, (int) $user['id'])) {
			$liveform->add_error(h(lang('The change could not be saved.')));
		} else {
			$liveform->add_notice($drawing_3d_on ? lang('3D drawings were switched on for this site.') : lang('3D drawings were switched off for this site.'));
			log_activity($drawing_3d_on ? lang('switched 3D drawings on') : lang('switched 3D drawings off'), $_SESSION['sessionusername']);
		}

	}

	if (($action === 'drawing_3d_share') && pg_drawing_3d_page_may_open($user)) {

		$drawing_3d_share = (isset($_POST['share']) && is_string($_POST['share'])) ? trim($_POST['share']) : '';

		if ((preg_match('/\A[0-9]{1,3}\z/', $drawing_3d_share) !== 1) || ((int) $drawing_3d_share > 100)) {
			$liveform->add_error(h(lang('The share is a whole number from 0 to 100.')));
		} elseif (!pg_drawing_3d_share_set((int) $drawing_3d_share)) {
			$liveform->add_error(h(lang('The change could not be saved.')));
		} else {
			$liveform->add_notice(lang('The share was saved.'));
			log_activity(lang(array('string' => 'set the share of the day\'s 3D drawings for applications to {var:1} %', 'vars' => (int) $drawing_3d_share)), $_SESSION['sessionusername']);
		}

	}

	// Cloudflare's token and zone, on its page, by an administrator. A typed
	// token is asked about at Cloudflare first and goes on, sealed, to the
	// form's second step, where its zone is chosen; only Save stores it. The
	// token is in no message, log line or box drawn back.
	if (in_array($action, array('cloudflare_check', 'cloudflare_save', 'cloudflare_remove'), true) && ((int) $user['role'] === 0)) {

		$cloudflare_refusal = pg_cloudflare_settings_refusal();
		$cloudflare_typed = (isset($_POST['cloudflare_token']) && is_string($_POST['cloudflare_token'])) ? trim($_POST['cloudflare_token']) : '';
		$cloudflare_checked = pg_cloudflare_check_open(isset($_POST['cloudflare_checked']) ? $_POST['cloudflare_checked'] : '', time());

		if ($cloudflare_refusal !== '') {

			$liveform->add_error(h($cloudflare_refusal));

		} elseif ($action === 'cloudflare_remove') {

			pg_cloudflare_connection_remove();

			$liveform->add_notice(lang(array('string' => '{var:1} was disconnected.', 'vars' => 'Cloudflare')));
			log_activity(lang(array('string' => 'removed the {var:1} connection', 'vars' => 'Cloudflare')), $_SESSION['sessionusername']);

		} elseif (($cloudflare_typed !== '') || (($action === 'cloudflare_check') && ($cloudflare_checked === ''))) {

			// A token typed: checked, and its zones offered on the next step.
			$cloudflare_token = pg_cloudflare_token_clean($cloudflare_typed);
			$cloudflare_check = ($cloudflare_token !== '') ? pg_cloudflare_check_token($cloudflare_token) : null;

			if ($cloudflare_typed === '') {
				$liveform->mark_error('cloudflare_token', h(lang('Paste the API token.')));
			} elseif ($cloudflare_token === '') {
				$liveform->mark_error('cloudflare_token', h(lang('This is not a Cloudflare API token: it is letters, digits, "-" and "_", with no spaces.')));
			} elseif (!$cloudflare_check['ok']) {
				$liveform->mark_error('cloudflare_token', h($cloudflare_check['reason']));
			} else {
				$liveform->assign_field_value('cloudflare_checked', pg_cloudflare_check_seal($cloudflare_token, time()));
				$liveform->assign_field_value('cloudflare_zones', json_encode($cloudflare_check['zones']));
			}

		} elseif ($cloudflare_checked !== '') {

			// The second step: the checked token with the zone chosen, read
			// again with it so only a zone the token reads is kept.
			$cloudflare_zone_id = pg_cloudflare_id_clean(isset($_POST['cloudflare_zone']) ? $_POST['cloudflare_zone'] : '');
			$cloudflare_zone = ($cloudflare_zone_id !== '') ? pg_cloudflare_zone_read($cloudflare_checked, $cloudflare_zone_id) : null;

			if (!is_array($cloudflare_zone) || !$cloudflare_zone['ok']) {
				$liveform->mark_error('cloudflare_token', h(is_array($cloudflare_zone) ? $cloudflare_zone['reason'] : lang('Choose the zone.')));
			} elseif (!pg_cloudflare_connection_save($cloudflare_checked, $cloudflare_zone['zone'], (int) $user['id'])) {
				$liveform->add_error(h(lang('The token could not be saved.')));
			} else {
				$liveform->add_notice(lang('The Cloudflare API token was saved.'));
				log_activity(lang(array('string' => 'changed the {var:1} connection', 'vars' => 'Cloudflare')) . ' (' . $cloudflare_zone['zone']['name'] . ')', $_SESSION['sessionusername']);
			}

		} elseif (isset($_POST['cloudflare_checked']) && is_string($_POST['cloudflare_checked']) && ($_POST['cloudflare_checked'] !== '')) {

			// The checked token waited too long, or cannot be opened.
			$liveform->mark_error('cloudflare_token', h(lang('The check has expired. Paste the token and check it again.')));

		} elseif (pg_cloudflare_connected()) {

			// Save with the box left empty keeps the stored token and zone.
			$liveform->add_notice(lang('The saved token was kept.'));

		} else {

			$liveform->mark_error('cloudflare_token', h(lang('Paste the API token.')));

		}

	}

	// The WhatsApp and İYS accounts, saved or removed on their pages under
	// the gate of the Communication cards they came from. The same checks as
	// the cards ran: a changed account is asked about at Meta or İYS first,
	// and a refusal is marked on its field with nothing written.
	if (in_array($action, array('whatsapp_save', 'whatsapp_remove', 'iys_save', 'iys_remove'), true) && connections_contact_may_manage($user)) {

		require_once(PG_FUNCTIONS_DIR . '/includes/fn/sms.php');
		require_once(PG_FUNCTIONS_DIR . '/includes/fn/whatsapp.php');
		require_once(PG_FUNCTIONS_DIR . '/includes/iys/settings.php');

		$contact_name = (strncmp($action, 'iys_', 4) === 0) ? 'İYS' : 'WhatsApp';

		if (in_array($action, array('whatsapp_remove', 'iys_remove'), true)) {

			$contact_forget = array('action' => 'forget', 'notices' => array(), 'test_to' => '');

			if ($action === 'iys_remove') {
				pg_iys_settings_save($contact_forget, (int) $user['id'], $liveform);
			} else {
				pg_whatsapp_settings_save($contact_forget, (int) $user['id'], $liveform);
			}

			$liveform->add_notice(lang(array('string' => '{var:1} was disconnected.', 'vars' => $contact_name)));
			log_activity(lang(array('string' => 'removed the {var:1} connection', 'vars' => $contact_name)), $_SESSION['sessionusername']);

		} else {

			$contact_decision = ($action === 'iys_save') ? pg_iys_settings_check($_POST, $liveform) : pg_whatsapp_settings_check($_POST, $liveform);

			if (is_array($contact_decision) && !$liveform->check_form_errors()) {

				if ($action === 'iys_save') {
					pg_iys_settings_save($contact_decision, (int) $user['id'], $liveform);
				} else {
					pg_whatsapp_settings_save($contact_decision, (int) $user['id'], $liveform);
				}

				if ($contact_decision['action'] !== 'none') {
					$liveform->add_notice(lang(array('string' => 'The {var:1} settings were saved.', 'vars' => $contact_name)));
					log_activity(lang(array('string' => 'changed the {var:1} connection', 'vars' => $contact_name)), $_SESSION['sessionusername']);
				}

			}

		}

	}

	// Mailchimp's key, list and sync, saved or removed on its page under the
	// gate of E-mail › Sending, where they were. The key, the list and the
	// store are asked about at Mailchimp first; a refusal is marked on its
	// field with nothing written.
	if (in_array($action, array('mailchimp_save', 'mailchimp_remove'), true) && connections_mail_sending_may_manage($user)) {

		require_once(PG_FUNCTIONS_DIR . '/includes/fn/mailchimp_settings.php');

		if ($action === 'mailchimp_remove') {

			pg_mailchimp_settings_forget((int) $user['id']);

			$liveform->add_notice(lang(array('string' => '{var:1} was disconnected.', 'vars' => 'Mailchimp')));
			log_activity(lang(array('string' => 'removed the {var:1} connection', 'vars' => 'Mailchimp')), $_SESSION['sessionusername']);

		} else {

			$mailchimp_decision = pg_mailchimp_settings_check($_POST, $liveform);

			if (!$liveform->check_form_errors()) {
				pg_mailchimp_settings_save($mailchimp_decision, (int) $user['id']);

				$liveform->add_notice(lang(array('string' => 'The {var:1} settings were saved.', 'vars' => 'Mailchimp')));
				log_activity(lang(array('string' => 'changed the {var:1} connection', 'vars' => 'Mailchimp')), $_SESSION['sessionusername']);
			}

		}

	}

	// An SMS provider's account, saved or removed on its page under the gate
	// of the SMS card it came from. The switch stays the card's: a save keeps
	// it as it was. A changed account is asked about at the provider first,
	// and a refusal is marked on its field with nothing written.
	if (in_array($action, array('sms_save', 'sms_remove'), true) && connections_contact_may_manage($user)) {

		require_once(PG_FUNCTIONS_DIR . '/includes/fn/sms.php');
		require_once(PG_FUNCTIONS_DIR . '/includes/fn/sms_inbox.php');

		$sms_provider = (isset($_POST['connections_return']) && is_string($_POST['connections_return'])) ? $_POST['connections_return'] : '';
		$sms_definition = pg_sms_provider_definition($sms_provider);

		if ($sms_definition !== null) {

			if ($action === 'sms_remove') {

				pg_sms_account_forget($sms_provider);

				$liveform->add_notice(lang(array('string' => '{var:1} was disconnected.', 'vars' => h($sms_definition['label']))));
				log_activity(lang(array('string' => 'removed the {var:1} connection', 'vars' => $sms_definition['label'])), $_SESSION['sessionusername']);

			} else {

				$sms_decision = pg_sms_account_check($_POST, $sms_provider, $liveform);

				if (!$liveform->check_form_errors() && pg_sms_account_save($sms_decision, (int) $user['id'], $liveform)) {
					$liveform->add_notice(lang(array('string' => 'The {var:1} settings were saved.', 'vars' => h($sms_definition['label']))));
					log_activity(lang(array('string' => 'changed the {var:1} connection', 'vars' => $sms_definition['label'])), $_SESSION['sessionusername']);
				}

			}

		}

	}

	// Google Analytics: the Google tag's settings, or the GA4 property whose
	// figures the dashboard shows, under the gate of the Visitor Tracking
	// card they came from; the write returns to the page.
	if (in_array($action, array('ga_tag_save', 'ga_figures'), true) && connections_privacy_may_manage($user)) {

		require_once(PG_FUNCTIONS_DIR . '/includes/fn/consent.php');
		require_once(PG_FUNCTIONS_DIR . '/includes/fn/google_analytics.php');

		if ($action === 'ga_tag_save') {

			$ga_tag = pg_ga_tag_input($_POST);

			if ($ga_tag['errors']) {
				foreach ($ga_tag['errors'] as $ga_error) {
					$liveform->add_error(h($ga_error));
				}
			} elseif (pg_ga_tag_save($ga_tag['values'])) {
				$liveform->add_notice(lang(array('string' => 'The {var:1} settings were saved.', 'vars' => 'Google Analytics')));
				log_activity(lang(array('string' => 'changed the {var:1} connection', 'vars' => 'Google Analytics')), $_SESSION['sessionusername']);

				// The switch for refusing visitors, drawn disabled (never
				// posted) while the cookie notice is off.
				$ga_cookieless = pg_ga_cookieless_change(pg_ga_cookieless(), !empty($_POST['ga_cookieless']), pg_consent_enabled());

				if ($ga_cookieless !== null) {
					pg_ga_cookieless_save($ga_cookieless);
				}
			}

		} else {

			// The messages carry Google's own words, so they are escaped whole.
			foreach (pg_ga_save_from_screen(array(
				'property' => (isset($_POST['ga_property']) && is_string($_POST['ga_property'])) ? $_POST['ga_property'] : '',
				'refresh'  => !empty($_POST['ga_refresh']),
				'unlink'   => !empty($_POST['ga_unlink']),
			)) as $ga_message) {
				if ($ga_message[0] === 'error') {
					$liveform->add_error(h($ga_message[1]));
				} else {
					$liveform->add_notice(h($ga_message[1]));
				}
			}

		}

	}

	// An address autocomplete provider's key or server, saved, tried or
	// removed on its page under the gate of the Address Autocomplete card it
	// came from. The switch stays the card's: a save keeps it as it was.
	if (in_array($action, array('addr_save', 'addr_remove'), true) && connections_commerce_may_manage($user)) {

		require_once(PG_FUNCTIONS_DIR . '/includes/fn/connections_screen.php');

		$addr_provider = (isset($_POST['connections_return']) && is_string($_POST['connections_return'])) ? $_POST['connections_return'] : '';
		$addr_definition = in_array($addr_provider, pg_connections_screen_address_pages(), true) ? pg_addr_provider_definition($addr_provider) : null;

		if ($addr_definition !== null) {

			if ($action === 'addr_remove') {

				pg_addr_account_forget($addr_provider);

				$liveform->add_notice(lang(array('string' => '{var:1} was disconnected.', 'vars' => h($addr_definition['label']))));
				log_activity(lang(array('string' => 'removed the {var:1} connection', 'vars' => $addr_definition['label'])), $_SESSION['sessionusername']);

			} else {

				$addr_app = pg_addr_app($addr_provider);
				$addr_decision = pg_addr_page_decide($addr_provider, $_POST, $addr_app, pg_addr_settings_refusal());

				foreach ($addr_decision['marks'] as $addr_field => $addr_mark) {
					$liveform->mark_error($addr_field, h($addr_mark));
				}

				if (!$liveform->check_form_errors() && pg_addr_page_save($addr_provider, $addr_decision, $addr_app, (int) $user['id'], $liveform)) {
					$liveform->add_notice(lang(array('string' => 'The {var:1} settings were saved.', 'vars' => h($addr_definition['label']))));
					log_activity(lang(array('string' => 'changed the {var:1} connection', 'vars' => $addr_definition['label'])), $_SESSION['sessionusername']);
				}

			}

		}

	}

	// Google reviews' Places API key and Place ID, saved, tried or removed on
	// its page under the gate of the Integrations card they came from. The
	// key is sealed and never drawn back.
	if (in_array($action, array('grev_save', 'grev_remove'), true) && connections_integrations_may_manage($user)) {

		if ($action === 'grev_remove') {

			pg_grev_page_remove();

			$liveform->add_notice(lang(array('string' => '{var:1} was disconnected.', 'vars' => h(lang('Google reviews')))));
			log_activity(lang(array('string' => 'removed the {var:1} connection', 'vars' => 'Google reviews')), $_SESSION['sessionusername']);

		} else {

			$grev_decision = pg_grev_page_decide($_POST, pg_grev_state());

			foreach ($grev_decision['marks'] as $grev_field => $grev_mark) {
				$liveform->mark_error($grev_field, h($grev_mark));
			}

			if (!$liveform->check_form_errors() && pg_grev_page_save($grev_decision, $liveform) && $grev_decision['changed']) {
				$liveform->add_notice(lang(array('string' => 'The {var:1} settings were saved.', 'vars' => h(lang('Google reviews')))));
				log_activity(lang(array('string' => 'changed the {var:1} connection', 'vars' => 'Google reviews')), $_SESSION['sessionusername']);
			}

		}

	}

	// Claude's routine address and token, saved on its page under the gate
	// of the Assistants and agents row they came from. The token is sealed
	// and never drawn back; "Save and try" then starts the routine once,
	// as the row's Try does. A Save that changes nothing writes nothing, as
	// a write clears the routine's last error and its wait.
	if (($action === 'claude_save') && connections_claude_may_manage($user)) {

		$claude_decision = ws_claude_routine_decision($_POST, ws_claude_config(true));
		$claude_saved = $claude_decision['write'] ? ws_claude_settings_save($claude_decision['input'], connections_workspace_viewer($user)) : array('refused' => array());

		foreach ($claude_saved['refused'] as $claude_field => $claude_sentence) {
			$liveform->mark_error('claude_' . $claude_field, h($claude_sentence));
		}

		if (!$liveform->check_form_errors()) {

			if ($claude_decision['write']) {
				$liveform->add_notice(lang('The Claude settings were saved.'));
				log_activity(lang(array('string' => 'changed the {var:1} connection', 'vars' => 'Claude')), $_SESSION['sessionusername']);
			}

			if (!empty($_POST['submit_try'])) {

				$claude_missing = ws_claude_missing();

				if (!empty($claude_missing)) {

					$liveform->add_error(h((string) reset($claude_missing)));

				} elseif (connections_ask('claude', 'Claude')) {

					$claude_fired = ws_claude_fire(true);

					if ($claude_fired['ok']) {
						$liveform->add_notice(lang('claude.ai started the routine. It finds nothing to do in the queue and stops; the run shows among the routine\'s runs on claude.ai.'));
					} else {
						$liveform->add_error(h($claude_fired['error']));
					}

				}

			}

		}

	}

	// A Slack, Teams or Telegram target saved, added or deleted on its
	// service's page under the gate of the Chat notifications card it came
	// from. Only a target of that service is touched; an address or token
	// the service does not give out is marked with nothing written. "Save
	// and send a test" sends at once, outside the queue, after the save.
	if (in_array($action, array('notify_save', 'notify_add', 'notify_delete'), true) && connections_chat_notify_may_manage($user)
		&& pg_connect_schema_ready() && pg_connect_can_seal()) {

		require_once(PG_FUNCTIONS_DIR . '/includes/fn/notify_channels_page.php');

		$notify_kind = (isset($_POST['connections_return']) && is_string($_POST['connections_return'])) ? $_POST['connections_return'] : '';
		$notify_kinds = pg_notify_channel_kinds();

		if (isset($notify_kinds[$notify_kind])) {

			$notify_now = pg_notify_targets(true);
			$notify_outcome = pg_notify_page_apply($action, $_POST, $notify_kind, $notify_now,
				array_keys(pg_ops_alert_codes()), array_keys(pg_notify_events()), substr(md5(uniqid('', true) . mt_rand()), 0, 16));

			foreach ($notify_outcome['marks'] as $notify_field => $notify_mark) {
				$liveform->mark_error($notify_field, h($notify_mark));
			}

			// The target's name after the write; a deleted one's before it.
			$notify_id = $notify_outcome['id'];
			$notify_label = isset($notify_outcome['targets'][$notify_id]['label']) ? (string) $notify_outcome['targets'][$notify_id]['label']
				: (isset($notify_now[$notify_id]['label']) ? (string) $notify_now[$notify_id]['label'] : '');

			if (!$liveform->check_form_errors() && $notify_outcome['changed']) {

				if (!pg_notify_targets_save($notify_outcome['targets'])) {

					$liveform->add_error(h(lang('This site has no encryption key, so the settings were not saved.')));

				} else {

					if ($action === 'notify_delete') {
						$liveform->add_notice(lang(array('string' => '{var:1} was deleted.', 'vars' => h($notify_label))));
					} elseif ($action === 'notify_add') {
						$liveform->add_notice(lang(array('string' => 'The target {var:1} was added.', 'vars' => h($notify_label))));
					} else {
						$liveform->add_notice(lang(array('string' => 'The {var:1} settings were saved.', 'vars' => h($notify_label))));
					}

					log_activity(lang(array('string' => 'changed the {var:1} connection', 'vars' => $notify_kinds[$notify_kind]['label'])), $_SESSION['sessionusername']);

				}

			}

			if (($action === 'notify_save') && !empty($_POST['submit_test']) && ($notify_id !== '') && !$liveform->check_form_errors()) {

				// The browser's other requests do not wait for the service.
				require_once(PG_FUNCTIONS_DIR . '/includes/fn/session_release.php');
				$connections_session = pg_session_release();
				$notify_test = pg_notify_test($notify_id);

				if ($notify_test['ok']) {
					$liveform->add_notice(lang(array('string' => 'The test message was sent to {var:1}.', 'vars' => array(h($notify_label)))));
				} else {
					$liveform->add_error(lang(array('string' => 'The test message to {var:1} was refused: {var:2}', 'vars' => array(h($notify_label), h($notify_test['error'])))));
				}

			}

		}

	}

	// Google Merchant Center: the account, its country, the feed's data
	// source and the product issues, on its page under the gate of the
	// Product Feeds card they came from. The messages carry Google's own
	// words, so they are escaped whole.
	if (($action === 'merchant_save') && connections_commerce_may_manage($user) && connections_ask('merchant_center', 'Google Merchant Center')) {

		$merchant_post = function ($name) {
			return (isset($_POST[$name]) && is_string($_POST[$name])) ? $_POST[$name] : '';
		};

		$merchant_messages = pg_merchant_save_from_screen(array(
			'account'  => $merchant_post('merchant_account'),
			'country'  => $merchant_post('merchant_center_country'),
			'register' => ($merchant_post('merchant_register') === '1'),
			'check'    => ($merchant_post('merchant_check') === '1'),
			'unlink'   => ($merchant_post('merchant_unlink') === '1'),
		));

		foreach ($merchant_messages as $merchant_message) {
			if ($merchant_message[0] === 'error') {
				$liveform->add_error(h($merchant_message[1]));
			} else {
				$liveform->add_notice(h($merchant_message[1]));
			}
		}

		if (!$merchant_messages) {
			$liveform->add_notice(lang(array('string' => 'The {var:1} settings were saved.', 'vars' => 'Google Merchant Center')));
		}

		log_activity(lang(array('string' => 'changed the {var:1} connection', 'vars' => 'Google Merchant Center')), $_SESSION['sessionusername']);

	}

	// An e-document provider's connection, saved, tried or removed on its
	// page under the gate of the E-Invoice card it came from: Paraşüt's
	// application and grant, or a driver's own fields (Logo İşbaşı). Which
	// provider carries the documents is still picked on the card.
	if (in_array($action, array('edoc_save', 'edoc_remove', 'parasut_save', 'parasut_remove'), true) && connections_accounting_may_manage($user)) {

		require_once(PG_FUNCTIONS_DIR . '/includes/fn/connections_screen.php');
		require_once(PG_FUNCTIONS_DIR . '/includes/erp/bootstrap.php');

		$edoc_code = (isset($_POST['connections_return']) && is_string($_POST['connections_return'])) ? $_POST['connections_return'] : '';
		$edoc_info = in_array($edoc_code, pg_connections_screen_accounting_pages(), true) ? erp_edoc_info($edoc_code) : null;
		$edoc_own = (substr($action, 0, 8) === 'parasut_');

		if (($edoc_info !== null) && ($edoc_own === ($edoc_code === 'parasut')) && (!$edoc_own || connections_ask('parasut', $edoc_info['label']))) {

			$edoc_label = $edoc_info['label'];

			if (in_array($action, array('edoc_remove', 'parasut_remove'), true)) {

				if ($edoc_own ? parasut_disconnect() : erp_edoc_credentials_forget($edoc_code)) {
					$liveform->add_notice(lang(array('string' => '{var:1} was disconnected.', 'vars' => h($edoc_label))));
					log_activity(lang(array('string' => 'removed the {var:1} connection', 'vars' => $edoc_label)), $_SESSION['sessionusername']);
				}

			} elseif ($edoc_own) {

				// The messages carry Paraşüt's own words, so they are escaped.
				$edoc_answer = parasut_page_save($_POST);

				foreach ($edoc_answer['notices'] as $edoc_line) {
					$liveform->add_notice(h($edoc_line));
				}

				foreach ($edoc_answer['warnings'] as $edoc_line) {
					$liveform->add_warning(h($edoc_line));
				}

				if (!$edoc_answer['notices']) {
					$liveform->add_notice(lang(array('string' => 'The {var:1} settings were saved.', 'vars' => h($edoc_label))));
				}

				log_activity(($edoc_answer['log'] !== '') ? $edoc_answer['log'] : lang(array('string' => 'changed the {var:1} connection', 'vars' => $edoc_label)), $_SESSION['sessionusername']);

			} else {

				// Nothing is stored while a required box would be left empty.
				$edoc_fields = erp_edoc_fields($edoc_code);
				$edoc_page = erp_edoc_page_post($edoc_code, $edoc_fields, $_POST);

				foreach ($edoc_fields as $edoc_field) {
					if (in_array($edoc_field['name'], erp_edoc_page_missing($edoc_fields, erp_edoc_credentials($edoc_code), $edoc_page), true)) {
						$liveform->mark_error('edoc_' . $edoc_code . '_' . $edoc_field['name'], h(lang(array('string' => '{var:1} is required.', 'vars' => $edoc_field['label']))));
					}
				}

				if (!$liveform->check_form_errors()) {

					if (erp_edoc_credentials_save($edoc_code, $edoc_page['posted'], $edoc_page['cleared'], $edoc_aside)) {
						$liveform->add_notice(lang(array('string' => 'The {var:1} settings were saved.', 'vars' => h($edoc_label))));

						if ($edoc_aside > 0) {
							$liveform->add_warning(lang(array('string' => 'This connection works in another company of {var:1} than before. The customer and supplier cards kept from the earlier one ({var:2}) were set aside, so no invoice is put on them. Read the cards again on the Account sync screen.', 'vars' => array(h($edoc_label), (int) $edoc_aside))));
						}

						log_activity(lang(array('string' => 'changed the {var:1} connection', 'vars' => $edoc_label)), $_SESSION['sessionusername']);
					} else {
						$liveform->add_error(lang('The database has not been upgraded yet. Run the software update first.'));
					}

					// Save and try: the provider is asked with what is stored,
					// and the answer is the page's "last checked" line.
					if (!empty($_POST['submit_try']) && !$liveform->check_form_errors()) {

						// The browser's other requests do not wait for the provider.
						require_once(PG_FUNCTIONS_DIR . '/includes/fn/session_release.php');
						$connections_session = pg_session_release();
						$edoc_test = erp_edoc_test($edoc_code);

						if (!empty($edoc_test['success'])) {
							$liveform->add_notice(lang(array('string' => '{var:1} accepted the credentials.', 'vars' => array(h($edoc_label)))) . ' ' . h((string) $edoc_test['message']));
						} else {
							$liveform->add_error(lang(array('string' => '{var:1} refused the connection: {var:2}', 'vars' => array(h($edoc_label), h((string) $edoc_test['message'])))));
						}

					}

				}

			}

		}

	}

	// Xero's organisation, accounts and tax rates, saved on its page under the gate of
	// Site Settings › Accounting.
	if (in_array($action, array('xero_organisation', 'xero_accounts', 'xero_tax_rates'), true) && connections_accounting_may_manage($user) && connections_ask('xero', 'Xero')) {

		require_once(PG_FUNCTIONS_DIR . '/includes/fn/xero_page.php');

		$xero_answer = pg_xero_page_save($action, $_POST);

		// The messages carry Xero's own words, so they are escaped.
		foreach ($xero_answer['messages'] as $xero_line) {
			if ($xero_line[0] === 'notice') {
				$liveform->add_notice(h($xero_line[1]));
			} elseif ($xero_line[0] === 'warning') {
				$liveform->add_warning(h($xero_line[1]));
			} else {
				$liveform->add_error(h($xero_line[1]));
			}
		}

		if ($xero_answer['log'] !== '') {
			log_activity($xero_answer['log'], $_SESSION['sessionusername']);
		}

	}

	// QuickBooks' environment, accounts and tax codes, saved on its page
	// under the gate of Site Settings › Accounting.
	if (in_array($action, array('quickbooks_environment', 'quickbooks_accounts', 'quickbooks_tax_codes'), true) && connections_accounting_may_manage($user) && connections_ask('quickbooks', 'QuickBooks')) {

		require_once(PG_FUNCTIONS_DIR . '/includes/fn/quickbooks_page.php');

		$quickbooks_answer = pg_quickbooks_page_save($action, $_POST);

		// The messages carry QuickBooks' own words, so they are escaped.
		foreach ($quickbooks_answer['messages'] as $quickbooks_line) {
			if ($quickbooks_line[0] === 'notice') {
				$liveform->add_notice(h($quickbooks_line[1]));
			} else {
				$liveform->add_error(h($quickbooks_line[1]));
			}
		}

		if ($quickbooks_answer['log'] !== '') {
			log_activity($quickbooks_answer['log'], $_SESSION['sessionusername']);
		}

	}

	// Try again on a failed accounting sync send, from the service's Events
	// card, under the gate of Site Settings › Accounting.
	if (($action === 'accounting_sync_again') && connections_accounting_may_manage($user)) {

		require_once(PG_FUNCTIONS_DIR . '/includes/fn/accounting_sync_log.php');

		pg_request_single_values(array('sync_row'));

		if (pg_accounting_sync_try_again(isset($_POST['sync_row']) ? (int) $_POST['sync_row'] : 0)) {
			$liveform->add_notice(h(lang('The send waits for the next run of the scheduled job.')));
		} else {
			$liveform->add_error(h(lang('That send cannot be tried again.')));
		}

	}

	// The Sign in with Google application, saved on Google's page under the
	// gate of the sign-in settings it came from. The switch that shows the
	// button stays there.
	if ($action === 'signin_google_save') {

		if (connections_signin_may_manage($user)) {

			$signin_client_id = (isset($_POST['oauth_google_client_id']) && is_string($_POST['oauth_google_client_id'])) ? trim($_POST['oauth_google_client_id']) : '';
			$signin_client_secret = (isset($_POST['oauth_google_client_secret']) && is_string($_POST['oauth_google_client_secret'])) ? trim($_POST['oauth_google_client_secret']) : '';

			if (mb_strlen($signin_client_id) > 255) {
				$liveform->add_error(lang('The client ID is too long.'));
			} elseif (mb_strlen($signin_client_secret) > 160) {
				$liveform->add_error(lang('The client secret is too long.'));
			} elseif (pg_signin_google_app_save($signin_client_id, $signin_client_secret)) {
				$liveform->add_notice(lang('The Sign in with Google application was saved.'));
				log_activity(lang('changed the Sign in with Google application'), $_SESSION['sessionusername']);
			} else {
				$liveform->add_error(lang('This site has no encryption key, so it cannot keep the secret.'));
			}

		}

		header('Location: ' . connections_after_write($screen_url . '?service=google#connections-signin'));
		exit();

	}

	// Sign in with Apple's application, saved or removed on its page under
	// the gate of the sign-in settings it came from, with the checks the
	// card ran: a refused field writes nothing. The switch that shows the
	// button stays on the card.
	if (in_array($action, array('apple_save', 'apple_remove'), true)) {

		if (connections_signin_may_manage($user)) {

			if (!pg_signin_schema_ready()) {
				$liveform->add_error(lang('The database has not been upgraded yet. Run the software update first.'));
			} elseif ($action === 'apple_remove') {

				pg_connect_app_remove('apple');

				$liveform->add_notice(lang(array('string' => '{var:1} was disconnected.', 'vars' => 'Sign in with Apple')));
				log_activity(lang(array('string' => 'removed the {var:1} connection', 'vars' => 'Sign in with Apple')), $_SESSION['sessionusername']);

			} else {

				$apple = pg_signin_apple_app_decide($_POST, pg_connect_can_seal());

				foreach ($apple['marks'] as $apple_field => $apple_mark) {
					$liveform->mark_error($apple_field, $apple_mark);
				}

				if (!$apple['marks']) {

					pg_connect_app_save(
						'apple',
						$apple['client_id'],
						($apple['private_key'] !== '') ? pg_signin_pem_private_key($apple['private_key']) : null,
						array('team_id' => $apple['team_id'], 'key_id' => $apple['key_id']),
						true,
						(int) $user['id']);

					$liveform->add_notice(lang(array('string' => 'The {var:1} application was saved.', 'vars' => 'Sign in with Apple')));
					log_activity(lang(array('string' => 'changed the {var:1} connection', 'vars' => 'Sign in with Apple')), $_SESSION['sessionusername']);

				}

			}

		}

		header('Location: ' . connections_after_write($screen_url . '?service=signin_apple'));
		exit();

	}

	// A card gateway's keys, saved or removed on its page under the gate of
	// the Payment Methods card they came from. A refused box writes nothing.
	// Which gateway takes cards, its Mode and Transaction Type are still
	// chosen on the card.
	if (in_array($action, array('gateway_save', 'gateway_remove'), true)) {

		$gateway_id = (isset($_POST['connections_return']) && is_string($_POST['connections_return'])) ? $_POST['connections_return'] : '';
		$gateway_definitions = pg_payment_gateway_connections();
		$gateway_definition = isset($gateway_definitions[$gateway_id]) ? $gateway_definitions[$gateway_id] : null;

		if (($gateway_definition !== null) && connections_commerce_may_manage($user)) {

			$gateway_stored = pg_payment_gateway_connection_stored();

			if ($action === 'gateway_remove') {

				$gateway_values = array_fill_keys(array_keys($gateway_definition['fields']), '');

			} else {

				$gateway_decision = pg_payment_gateway_keys_decide($gateway_definition, $_POST, $gateway_stored, defined('ENCRYPTION_KEY') ? (string) ENCRYPTION_KEY : '');

				foreach ($gateway_decision['marks'] as $gateway_field => $gateway_mark) {
					$liveform->mark_error($gateway_field, $gateway_mark);
				}

				$gateway_values = $gateway_decision['values'];

			}

			if ($gateway_values) {

				$gateway_sets = array();

				foreach ($gateway_values as $gateway_column => $gateway_value) {
					$gateway_sets[] = $gateway_column . " = '" . escape($gateway_value) . "'";
				}

				db("UPDATE config SET " . implode(', ', $gateway_sets) . ", last_modified_user_id = '" . (int) $user['id'] . "', last_modified_timestamp = UNIX_TIMESTAMP()");

				// A classic gateway's key decides its mode on System Status.
				pg_system_status_forget();

			}

			if ($action === 'gateway_remove') {
				$liveform->add_notice(lang(array('string' => '{var:1} was disconnected.', 'vars' => $gateway_definition['label'])));
				log_activity(lang(array('string' => 'removed the {var:1} connection', 'vars' => $gateway_definition['label'])), $_SESSION['sessionusername']);
			} elseif (!$liveform->check_form_errors() && $gateway_values) {
				$liveform->add_notice(lang(array('string' => 'The {var:1} keys were saved.', 'vars' => $gateway_definition['label'])) . connections_payment_saved_next($gateway_id));
				log_activity(lang(array('string' => 'changed the {var:1} connection', 'vars' => $gateway_definition['label'])), $_SESSION['sessionusername']);
			}

		}

		header('Location: ' . connections_after_write($screen_url . (($gateway_definition !== null) ? '?service=' . $gateway_id : '')));
		exit();

	}

	// Stripe's, PayPal Checkout's or PayTR's keys, saved or removed on its
	// page under the gate of the Payment Methods card they came from. A
	// refused box writes nothing; the driver's Mode and other choices, and
	// whether it takes payments, are still set on the card.
	if (in_array($action, array('driver_save', 'driver_remove'), true)) {

		$driver_id = (isset($_POST['connections_return']) && is_string($_POST['connections_return'])) ? $_POST['connections_return'] : '';
		$driver_definition = pg_payment_driver_has_page($driver_id) ? pg_payment_driver($driver_id) : null;

		if (($driver_definition !== null) && connections_commerce_may_manage($user)) {

			$driver_fields = pg_payment_fields($driver_id);
			$driver_settings = pg_payment_settings($driver_id);

			if ($action === 'driver_remove') {

				if (pg_payment_settings_forget_keys($driver_id, $user['id'])) {
					pg_system_status_forget();
					$liveform->add_notice(lang(array('string' => '{var:1} was disconnected.', 'vars' => $driver_definition['label'])));
					log_activity(lang(array('string' => 'removed the {var:1} connection', 'vars' => $driver_definition['label'])), $_SESSION['sessionusername']);
				}

			} else {

				// Its keys are required while it takes payments.
				$driver_active = ($driver_definition['kind'] === 'card')
					? (defined('ECOMMERCE_CREDIT_DEBIT_CARD') && ECOMMERCE_CREDIT_DEBIT_CARD && defined('ECOMMERCE_PAYMENT_GATEWAY') && (ECOMMERCE_PAYMENT_GATEWAY === $driver_definition['gateway']))
					: $driver_settings['enabled'];
				$driver_decision = pg_payment_settings_decide($driver_definition, pg_payment_fields_part($driver_fields, 'keys'),
					pg_payment_driver_page_post($driver_definition, $driver_fields, $_POST, $driver_settings), $driver_settings, $driver_active);

				foreach ($driver_decision['marks'] as $driver_input => $driver_mark) {
					$liveform->mark_error($driver_input, $driver_mark);
				}

				if (($driver_decision['secrets'] !== array()) && !pg_connect_can_seal()) {
					$liveform->mark_error(pg_payment_input_name($driver_id, (string) key($driver_decision['secrets'])), lang('This site has no encryption key, so it cannot keep the keys of a payment service.'));
				}

				if (!$liveform->check_form_errors() && $driver_decision['changed']) {
					pg_payment_settings_store($driver_id, $driver_decision['values'], $driver_decision['secrets'], $driver_decision['enabled'], $user['id']);
					// The keys decide the driver's mode on System Status.
					pg_system_status_forget();
					$liveform->add_notice(lang(array('string' => 'The {var:1} keys were saved.', 'vars' => $driver_definition['label'])) . connections_payment_saved_next($driver_id, $driver_id));
					log_activity(lang(array('string' => 'changed the {var:1} connection', 'vars' => $driver_definition['label'])), $_SESSION['sessionusername']);
				}

			}

		}

		header('Location: ' . connections_after_write($screen_url . (($driver_definition !== null) ? '?service=' . $driver_id : '')));
		exit();

	}

	// PayPal Express Checkout's keys (on PayPal's page) or Givex's, saved or
	// removed under the gate of the card they came from. A refused box
	// writes nothing; the switch, Transaction Type and Mode stay on the card.
	if (in_array($action, array('method_save', 'method_remove'), true)) {

		$method_page = (isset($_POST['connections_return']) && is_string($_POST['connections_return'])) ? $_POST['connections_return'] : '';
		$method_id = pg_payment_method_connection_for_page($method_page);
		$method_definitions = pg_payment_method_connections();
		$method_definition = ($method_id !== '') ? $method_definitions[$method_id] : null;

		if (($method_definition !== null) && connections_commerce_may_manage($user)) {

			if ($action === 'method_remove') {

				$method_values = array_fill_keys(array_keys($method_definition['fields']), '');

			} else {

				$method_decision = pg_payment_method_keys_decide($method_id, $method_definition, $_POST, pg_payment_method_connection_stored(), defined('ENCRYPTION_KEY') ? (string) ENCRYPTION_KEY : '');

				foreach ($method_decision['marks'] as $method_field => $method_mark) {
					$liveform->mark_error($method_field, $method_mark);
				}

				$method_values = $method_decision['values'];

			}

			if ($method_values) {

				$method_sets = array();

				foreach ($method_values as $method_column => $method_value) {
					$method_sets[] = $method_column . " = '" . escape($method_value) . "'";
				}

				db("UPDATE config SET " . implode(', ', $method_sets) . ", last_modified_user_id = '" . (int) $user['id'] . "', last_modified_timestamp = UNIX_TIMESTAMP()");

			}

			if ($action === 'method_remove') {
				$liveform->add_notice(lang(array('string' => '{var:1} was disconnected.', 'vars' => $method_definition['label'])));
				log_activity(lang(array('string' => 'removed the {var:1} connection', 'vars' => $method_definition['label'])), $_SESSION['sessionusername']);
			} elseif (!$liveform->check_form_errors() && $method_values) {
				$liveform->add_notice(lang(array('string' => 'The {var:1} keys were saved.', 'vars' => $method_definition['label'])) . connections_payment_saved_next($method_definition['page'], $method_id));
				log_activity(lang(array('string' => 'changed the {var:1} connection', 'vars' => $method_definition['label'])), $_SESSION['sessionusername']);
			}

		}

		header('Location: ' . connections_after_write($screen_url . (($method_definition !== null) ? '?service=' . $method_definition['page'] : '')));
		exit();

	}

	// A carrier label service's keys, saved, tried or removed on its page
	// under the gate of the Shipping card they came from. A refused box
	// writes nothing; the switch and the service's other choices are still
	// set on the card.
	if (in_array($action, array('label_save', 'label_remove'), true)) {

		$label_id = (isset($_POST['connections_return']) && is_string($_POST['connections_return'])) ? $_POST['connections_return'] : '';
		$label_definition = in_array($label_id, pg_connections_screen_label_pages(), true) ? pg_label_driver($label_id) : null;

		if (($label_definition !== null) && connections_commerce_may_manage($user)) {

			require_once(PG_FUNCTIONS_DIR . '/includes/fn/carrier_webhook.php');

			if ($action === 'label_remove') {

				// The status webhook goes first, while the keys can still
				// reach the service.
				pg_carrier_webhook_sync($label_id, array('enabled' => false, 'secrets' => array()), $liveform);

				if (pg_label_forget_keys($label_id, $user['id'])) {
					$liveform->add_notice(lang(array('string' => '{var:1} was disconnected.', 'vars' => $label_definition['label'])));
					log_activity(lang(array('string' => 'removed the {var:1} connection', 'vars' => $label_definition['label'])), $_SESSION['sessionusername']);
				}

			} else {

				$label_fields = pg_label_fields($label_id);
				$label_settings = pg_label_settings($label_id);
				$label_decision = pg_label_settings_decide($label_id, pg_label_fields_part($label_fields, 'keys'),
					pg_label_page_post($label_id, $label_fields, $_POST, $label_settings), $label_settings);

				foreach ($label_decision['marks'] as $label_input => $label_mark) {
					$liveform->mark_error($label_input, $label_mark);
				}

				if ($label_decision['changed'] && !pg_connect_schema_ready()) {
					$liveform->add_error(lang('The database has not been upgraded yet. Run the software update first.'));
				} elseif (($label_decision['secrets'] !== array()) && !pg_connect_can_seal()) {
					$liveform->mark_error(pg_label_input_name($label_id, (string) key($label_decision['secrets'])), lang('This site has no encryption key, so it cannot keep the keys of a carrier label service.'));
				}

				if (!$liveform->check_form_errors()) {

					// Stored, then the connection test when Save and try was
					// pressed, and the status webhook for newly typed keys.
					pg_label_settings_save(array($label_id => $label_decision), (int) $user['id'], $liveform);

					if ($label_decision['changed']) {
						$liveform->add_notice(lang(array('string' => 'The {var:1} keys were saved.', 'vars' => $label_definition['label'])));
						log_activity(lang(array('string' => 'changed the {var:1} connection', 'vars' => $label_definition['label'])), $_SESSION['sessionusername']);
					}

				}

			}

		}

		header('Location: ' . connections_after_write($screen_url . (($label_definition !== null) ? '?service=' . $label_id : '')));
		exit();

	}

	// UPS's, FedEx's or USPS's application, saved, tried or removed on its
	// page under the gate of the Shipping card it came from. The environment,
	// the switches and the account numbers are still set on the card.
	if (in_array($action, array('carrier_save', 'carrier_remove'), true)) {

		$carrier_id = (isset($_POST['connections_return']) && is_string($_POST['connections_return'])) ? $_POST['connections_return'] : '';
		$carrier_definition = in_array($carrier_id, pg_connections_screen_carrier_pages(), true) ? pg_carrier_api_definition($carrier_id) : null;

		if (($carrier_definition !== null) && connections_commerce_may_manage($user)) {

			if ($action === 'carrier_remove') {

				if (pg_carrier_api_forget($carrier_id, $user['id'])) {
					$liveform->add_notice(lang(array('string' => '{var:1} was disconnected.', 'vars' => $carrier_definition['label'])));
					log_activity(lang(array('string' => 'removed the {var:1} connection', 'vars' => $carrier_definition['label'])), $_SESSION['sessionusername']);
				}

			} else {

				$carrier_app = pg_carrier_api_app($carrier_id);
				$carrier_decision = pg_carrier_api_keys_decide($carrier_id, $_POST, $carrier_app, pg_carrier_api_switched_on($carrier_id));

				foreach ($carrier_decision['marks'] as $carrier_input => $carrier_mark) {
					$liveform->mark_error($carrier_input, $carrier_mark);
				}

				if (!$liveform->check_form_errors() && $carrier_decision['changed']) {

					if (pg_carrier_api_save($carrier_id, $carrier_decision['client_id'], $carrier_decision['client_secret'], $carrier_app['environment'], (int) $user['id'])) {
						$liveform->add_notice(lang(array('string' => 'The {var:1} keys were saved.', 'vars' => $carrier_definition['label'])));
						log_activity(lang(array('string' => 'changed the {var:1} connection', 'vars' => $carrier_definition['label'])), $_SESSION['sessionusername']);
					} else {
						$liveform->add_error(lang(array(
							'string' => 'The {var:1} credentials were not saved: {var:2}',
							'vars'   => array($carrier_definition['label'], !pg_connect_schema_ready()
								? lang('The database has not been upgraded yet. Run the software update first.')
								: lang('This site has no encryption key, so it cannot keep the client secret of a carrier.')))));
					}

				}

				// Save and try: a token is asked for with the stored keys.
				if (!$liveform->check_form_errors() && !empty($_POST['submit_try'])) {

					$carrier_token = pg_carrier_api_token($carrier_id, true);

					if ($carrier_token['token'] !== '') {
						$liveform->add_notice(lang(array('string' => '{var:1} accepted the credentials.', 'vars' => array($carrier_definition['label']))));
					} else {
						$liveform->add_error(lang(array('string' => '{var:1} refused the connection: {var:2}', 'vars' => array($carrier_definition['label'], h($carrier_token['error'])))));
					}

				}

			}

		}

		header('Location: ' . connections_after_write($screen_url . (($carrier_definition !== null) ? '?service=' . $carrier_id : '')));
		exit();

	}

	// A CAPTCHA provider's keys, saved or removed on its page under the gate
	// of the Spam Protection card they came from. The card's checks run as
	// before: changed keys of the provider forms use are asked about first,
	// and a refusal is marked with nothing written. Which provider forms use
	// is still chosen on the card.
	if (in_array($action, array('captcha_save', 'captcha_remove'), true)) {

		$captcha_provider = (isset($_POST['connections_return']) && is_string($_POST['connections_return'])) ? $_POST['connections_return'] : '';
		$captcha_definition = pg_captcha_provider_definition($captcha_provider);

		if (($captcha_definition !== null) && connections_signin_may_manage($user)) {

			if ($action === 'captcha_remove') {

				pg_connect_app_remove(pg_captcha_app_key($captcha_provider));

				$liveform->add_notice(lang(array('string' => '{var:1} was disconnected.', 'vars' => $captcha_definition['label'])));
				log_activity(lang(array('string' => 'removed the {var:1} connection', 'vars' => $captcha_definition['label'])), $_SESSION['sessionusername']);

			} else {

				$captcha_apps = array();

				foreach (array_keys(pg_captcha_providers()) as $captcha_key) {
					$captcha_apps[$captcha_key] = pg_captcha_app($captcha_key);
				}

				$captcha_field = 'captcha_' . $captcha_provider . '_';
				$captcha_decision = pg_captcha_settings_check(array(
					'captcha_provider'            => pg_captcha_settings_selected($captcha_apps),
					$captcha_field . 'site_key'   => (isset($_POST[$captcha_field . 'site_key']) && is_string($_POST[$captcha_field . 'site_key'])) ? $_POST[$captcha_field . 'site_key'] : '',
					$captcha_field . 'secret'     => (isset($_POST[$captcha_field . 'secret']) && is_string($_POST[$captcha_field . 'secret'])) ? $_POST[$captcha_field . 'secret'] : '',
				), $liveform);

				if (!$liveform->check_form_errors()) {

					pg_captcha_settings_save($captcha_decision, (int) $user['id'], $liveform);

					if ($captcha_decision['apps'][$captcha_provider]['action'] !== 'none') {
						$liveform->add_notice(lang(array('string' => 'The {var:1} keys were saved.', 'vars' => $captcha_definition['label'])));
						log_activity(lang(array('string' => 'changed the {var:1} connection', 'vars' => $captcha_definition['label'])), $_SESSION['sessionusername']);
					}

					// Save and try: the stored keys are asked about with a
					// made-up token, as the card's check does.
					if (!empty($_POST['submit_try'])) {

						$captcha_app = pg_captcha_app($captcha_provider);
						$captcha_try = pg_captcha_verify_request($captcha_provider, $captcha_app['site_key'], $captcha_app['secret'], 'pinegrap-settings-check', '');

						if ($captcha_try['outcome'] === 'misconfigured') {
							$liveform->add_error(lang(array('string' => '{var:1} did not accept these keys ({var:2}).', 'vars' => array(h($captcha_definition['label']), h($captcha_try['detail'])))));
						} elseif ($captcha_try['outcome'] === 'unavailable') {
							$liveform->add_error(lang(array('string' => '{var:1} could not be reached from this server ({var:2}).', 'vars' => array(h($captcha_definition['label']), h($captcha_try['detail'])))));
						} else {
							$liveform->add_notice(lang(array('string' => '{var:1} answered.', 'vars' => $captcha_definition['label'])));
						}

					}

				}

			}

		}

		header('Location: ' . connections_after_write($screen_url . (($captcha_definition !== null) ? '?service=' . $captcha_provider : '')));
		exit();

	}

	// The provider whose panel opens again after the write.
	$return_provider = '';

	if ($action === 'save_app') {

		$provider_key = isset($_POST['provider']) ? (string) $_POST['provider'] : '';

		pg_connections_provider_gate($provider_key, $user);

		if (isset($providers[$provider_key])) {

			$provider = $providers[$provider_key];
			$return_provider = $provider_key;

			$options = array();
			$option_error = '';
			$option_error_key = '';

			foreach ($provider['options'] as $option_key => $option) {

				$value = (isset($_POST['option_' . $option_key]) && is_string($_POST['option_' . $option_key]))
					? trim($_POST['option_' . $option_key])
					: '';

				$options[$option_key] = ($value !== '') ? mb_substr($value, 0, 100) : (string) $option['default'];

				// A value the provider cannot read is refused, never kept
				// and replaced by the default at connection time.
				if (($option_error === '') && !pg_connect_option_valid($option, $options[$option_key])) {
					$option_error = isset($option['invalid']) ? $option['invalid'] : $option['label'];
					$option_error_key = $option_key;
				}

			}

			$client_id = (isset($_POST['client_id']) && is_string($_POST['client_id'])) ? trim($_POST['client_id']) : '';
			$client_secret = (isset($_POST['client_secret']) && is_string($_POST['client_secret'])) ? trim($_POST['client_secret']) : '';

			// What was typed, for the form after a refused save; without it the
			// redirect below drew the stored values and everything typed was
			// lost. The secret is never kept here.
			$draft = array(
				'provider'   => $provider_key,
				'client_id'  => mb_substr($client_id, 0, 1000),
				'options'    => $options,
				'invalid'    => $option_error_key,
				'enabled'    => !empty($_POST['enabled']),
				'had_secret' => ($client_secret !== '')
			);

			if (mb_strlen($client_id) > 255) {

				$liveform->add_error(lang('The client ID is too long.'));

				$draft['invalid'] = 'client_id';

				$_SESSION['software']['connections_draft'] = $draft;

			} elseif ($option_error !== '') {

				$liveform->add_error(h($option_error));

				$_SESSION['software']['connections_draft'] = $draft;

			} elseif (pg_connect_app_save($provider_key, $client_id, $client_secret, $options, !empty($_POST['enabled']), (int) $user['id'])) {

				$liveform->add_notice(lang(array('string' => 'The {var:1} application was saved.', 'vars' => $provider['label'])));

				// Paraşüt's environment is saved with its client; the select
				// is read-only, and the save refused, while the site is
				// connected.
				if (($provider_key === 'parasut') && parasut_environment_save($_POST['parasut_environment'] ?? null)) {
					log_activity(lang(array('string' => 'set the Paraşüt environment to {var:1}', 'vars' => parasut_environment_value($_POST['parasut_environment']))), $_SESSION['sessionusername']);
				}

				log_activity(lang(array('string' => 'changed the {var:1} application of connected accounts', 'vars' => $provider['label'])), $_SESSION['sessionusername']);

				// Save and try: each of the site's accounts of the provider is
				// checked through the application just saved.
				if (!empty($_POST['submit_try'])) {

					$tried = 0;

					foreach (pg_connect_accounts(array('provider' => $provider_key, 'user_id' => 0)) as $account) {

						$tried++;
						connections_check_account($account, $liveform);

					}

					if ($tried === 0) {
						$liveform->add_notice(lang('No account is connected yet, so nothing was tried.'));
					}

				}

			} else {

				$liveform->add_error(lang('This site has no encryption key, so it cannot keep the permissions of a connected account.'));

				$_SESSION['software']['connections_draft'] = $draft;

			}

		}

	} elseif ($action === 'remove_app') {

		$return_provider = 'google';

		// Only Google has an application to fall back to (Sign in with
		// Google); for the others removing it would just stop every account.
		if (pg_signin_google_app() !== null) {

			pg_connect_app_remove('google');

			$liveform->add_notice(lang('Google features use the Sign in with Google application again.'));

			log_activity(lang(array('string' => 'removed the {var:1} application of connected accounts', 'vars' => 'Google')), $_SESSION['sessionusername']);

		}

	} elseif ($action === 'check') {

		$account = pg_connect_account(isset($_POST['connection_id']) ? (int) $_POST['connection_id'] : 0);

		if (is_array($account) && ($account['user_id'] === 0)) {

			pg_connections_provider_gate($account['provider'], $user);

			$return_provider = $account['provider'];
			connections_ask('', '');
			connections_check_account($account, $liveform);

		}

	} elseif ($action === 'disconnect') {

		$account = pg_connect_account(isset($_POST['connection_id']) ? (int) $_POST['connection_id'] : 0);

		if (is_array($account) && ($account['user_id'] === 0)) {
			pg_connections_provider_gate($account['provider'], $user);
			$return_provider = $account['provider'];
		}

		if (is_array($account) && ($account['user_id'] === 0) && connections_ask($account['provider'], $account['label'])) {

			$ended = pg_connect_disconnect($account['id']);

			// A webhook GitHub would not delete still posts to the site, and
			// with its link gone nothing on the site names it any more.
			if (is_array($ended) && !empty($ended['hooks_kept'])) {
				$liveform->add_warning(lang(array(
					'string' => 'GitHub kept the webhooks of these repositories; delete them there under Settings › Webhooks: {var:1}',
					'vars'   => h(implode(', ', $ended['hooks_kept'])))));
			}

			// The organisation and accounts read through it go with it.
			if ($account['provider'] === 'xero') {
				require_once(PG_FUNCTIONS_DIR . '/includes/fn/xero.php');
				xero_forget();
			} elseif ($account['provider'] === 'quickbooks') {
				require_once(PG_FUNCTIONS_DIR . '/includes/fn/quickbooks.php');
				quickbooks_forget();
			}

			$liveform->add_notice(lang(array('string' => '{var:1} was disconnected.', 'vars' => h($account['label']))));

			log_activity(lang(array(
				'string' => 'disconnected the {var:1} account {var:2}',
				'vars'   => array(isset($providers[$account['provider']]) ? $providers[$account['provider']]['label'] : $account['provider'], $account['label']))),
				$_SESSION['sessionusername']);

		}

	}

	// A write from a service's page goes back to that page.
	$return_service = (isset($_POST['connections_return']) && is_string($_POST['connections_return'])
		&& preg_match('/^[a-z0-9_]{1,60}$/', $_POST['connections_return'])) ? $_POST['connections_return'] : '';

	if ($return_service !== '') {
		header('Location: ' . connections_after_write($screen_url . '?service=' . $return_service));
		exit();
	}

	// A provider whose application is set up on a service's page returns there.
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/connections_screen.php');

	$page_service = array_search($return_provider, pg_connections_screen_page_providers(), true);

	if ($page_service !== false) {
		header('Location: ' . connections_after_write($screen_url . '?service=' . $page_service));
		exit();
	}

	header('Location: ' . connections_after_write($screen_url . (($return_provider !== '') ? '#connections-' . rawurlencode($return_provider) : '')));

	exit();

}

/* ---------------------------------------------------------------------------
   Reads
   --------------------------------------------------------------------------- */

require_once(PG_FUNCTIONS_DIR . '/includes/fn/connections_screen.php');

if (!defined('PG_SETTINGS_MENU')) {
	define('PG_SETTINGS_MENU', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/settings/registry.php');

$flash = pg_connect_flash_take();

if (is_array($flash)) {

	if ($flash['kind'] === 'error') {
		$liveform->add_error(h($flash['text']));
	} else {
		$liveform->add_notice(h($flash['text']));
	}

	// Back from Paraşüt's sign-in: the company is read once, now, and its
	// number fills the box under Advanced.
	$flash_account = (($flash['kind'] === 'notice') && ((int) $flash['connection_id'] > 0)) ? pg_connect_account((int) $flash['connection_id']) : null;

	if (is_array($flash_account) && ($flash_account['provider'] === 'parasut') && ((int) $flash_account['user_id'] === 0) && connections_accounting_may_manage($user)) {

		$parasut_answer = connections_drawn(function () use ($flash_account) {
			return parasut_devhub_after_connect((int) $flash_account['id']);
		});

		// The messages carry Paraşüt's own words, so they are escaped.
		foreach ($parasut_answer['notices'] as $parasut_line) {
			$liveform->add_notice(h($parasut_line));
		}

		foreach ($parasut_answer['warnings'] as $parasut_line) {
			$liveform->add_warning(h($parasut_line));
		}

		if ($parasut_answer['log'] !== '') {
			log_activity($parasut_answer['log'], $_SESSION['sessionusername']);
		}

	}

	// Back from Xero's or QuickBooks' sign-in: the organisations Xero
	// allowed are read once, now, and the one the site uses is picked;
	// QuickBooks' company is the one the return address named (realmId).
	if (is_array($flash_account) && in_array($flash_account['provider'], array('xero', 'quickbooks'), true) && ((int) $flash_account['user_id'] === 0) && connections_accounting_may_manage($user)) {

		if ($flash_account['provider'] === 'xero') {
			require_once(PG_FUNCTIONS_DIR . '/includes/fn/xero.php');
			$books_connected = connections_drawn(function () use ($flash_account) {
				return xero_after_connect((int) $flash_account['id']);
			});
		} else {
			require_once(PG_FUNCTIONS_DIR . '/includes/fn/quickbooks.php');
			$books_connected = connections_drawn(function () use ($flash, $flash_account) {
				return quickbooks_after_connect((int) $flash_account['id'],
					(isset($flash['params']['realmId']) && is_string($flash['params']['realmId'])) ? $flash['params']['realmId'] : '');
			});
		}

		// The messages carry the service's own words, so they are escaped.
		foreach ($books_connected['notices'] as $books_line) {
			$liveform->add_notice(h($books_line));
		}

		foreach ($books_connected['warnings'] as $books_line) {
			$liveform->add_warning(h($books_line));
		}

		if ($books_connected['log'] !== '') {
			log_activity($books_connected['log'], $_SESSION['sessionusername']);
		}

	}

}

$can_seal = pg_connect_can_seal();

// The values of a save that was refused, shown once in that provider's form.
$draft = null;

if (isset($_SESSION['software']['connections_draft']) && is_array($_SESSION['software']['connections_draft'])) {

	$draft = $_SESSION['software']['connections_draft'];

	unset($_SESSION['software']['connections_draft']);

}

$redirect_uri = pg_connect_redirect_uri();

$query = (isset($_GET['q']) && is_string($_GET['q'])) ? mb_substr(trim($_GET['q']), 0, 100) : '';
$filter = (isset($_GET['state']) && in_array($_GET['state'], array('attention', 'connected', 'not_connected'), true)) ? $_GET['state'] : '';

function connections_ago($timestamp) {

	$timestamp = (int) $timestamp;

	return ($timestamp > 0)
		? strip_tags(get_relative_time(array('timestamp' => $timestamp)))
		: lang('Never');

}

// An account's pill. An active row whose last error says the provider
// refused the site's application (pg_connect_app_rejected()) stays active,
// since connecting it again cannot help, but no longer reads Working; nor
// does one whose renewal the provider refused (pg_connect_renewal_refused()).
function connections_status_badge($status, $last_error = '') {

	if (($status === 'active') && pg_connect_app_rejected($last_error)) {
		return '<span class="pg-pill pg-tone-amber">' . h(lang('Application rejected')) . '</span>';
	}

	if (connections_account_renewal_refused($status, $last_error)) {
		return '<span class="pg-pill pg-tone-amber">' . h(lang('Renewal refused')) . '</span>';
	}

	if ($status === 'active') {
		return '<span class="pg-pill pg-tone-teal">' . h(lang('Working')) . '</span>';
	}

	if ($status === 'reauth') {
		return '<span class="pg-pill pg-tone-amber">' . h(lang('Must be connected again')) . '</span>';
	}

	return '<span class="pg-pill pg-tone-gray">' . h(lang('Off')) . '</span>';

}

// Whether an active account's provider refused to renew it.
function connections_account_renewal_refused($status, $last_error) {

	return ($status === 'active') && pg_connect_renewal_refused($last_error);

}

// Whether an account is offered Connect again: it stopped, or its renewal
// was refused.
function connections_account_connects_again($account) {

	return ($account['status'] === 'reauth') || connections_account_renewal_refused($account['status'], $account['last_error']);

}

// Whether the provider refused the application on one of these accounts.
function connections_app_rejected($accounts) {

	foreach ((array) $accounts as $account) {
		if (($account['status'] === 'active') && pg_connect_app_rejected($account['last_error'])) {
			return true;
		}
	}

	return false;

}

// An application's pill: Rejected by the provider while one of its accounts
// says so, Ready, Off or Not set up.
function connections_app_pill($app, $accounts, $provider) {

	if (pg_connect_app_ready($app) && connections_app_rejected($accounts)) {
		return '<span class="pg-pill pg-tone-amber">' . h(lang(array('string' => 'Rejected by {var:1}', 'vars' => $provider['label']))) . '</span>';
	}

	if (pg_connect_app_ready($app)) {
		return '<span class="pg-pill pg-tone-teal">' . h(lang('Ready')) . '</span>';
	}

	if (is_array($app) && !$app['enabled']) {
		return '<span class="pg-pill pg-tone-gray">' . h(lang('Off')) . '</span>';
	}

	return '<span class="pg-pill pg-tone-gray">' . h(lang('Not set up')) . '</span>';

}

// A row's state as its pill; a row whose state cannot be read says so in
// plain text, with no pill.
function connections_state_pill($state) {

	$pills = array(
		'attention'     => array('amber', lang('Needs attention')),
		'connected'     => array('teal', lang('Connected')),
		'unused'        => array('blue', lang('Keys saved, not in use')),
		'not_connected' => array('gray', lang('Not connected')),
		'off'           => array('gray', lang('Off')),
	);

	if (!isset($pills[$state])) {
		return '<span class="pg-text-meta text-nowrap">' . h(lang('State cannot be read')) . '</span>';
	}

	return '<span class="pg-pill pg-tone-' . $pills[$state][0] . '">' . h($pills[$state][1]) . '</span>';

}

// A list row's pill: the row's own words when it carries them (Google
// Analytics' two-part state, pg_ga_two_part_state()), else its state's.
function connections_row_pill($row) {

	if (isset($row['pill']['tone'], $row['pill']['text'])) {
		return '<span class="pg-pill pg-tone-' . h($row['pill']['tone']) . '">' . h($row['pill']['text']) . '</span>';
	}

	return connections_state_pill($row['state']);

}

/* The places the user may open: the Site Settings categories and the
   System tools screens, each under its own gate. */

$open_categories = array();
$category_list = pg_settings_categories();

$open_category_list = pg_settings_categories_for($user, null, $category_list);

foreach ($open_category_list as $category_key => $category) {
	$open_categories[$category_key] = true;
}

$tool_labels = pg_connections_user_tools($user);

$is_manager = ((int) $user['role'] <= 2);

// Where a place is, in words, and its address.
function connections_place($place, $category_list, $tool_labels) {

	if (preg_match('~^#settings/([a-z_]+)/(pgset-[a-z0-9-]+)$~', $place, $match)) {

		$category = isset($category_list[$match[1]]) ? $category_list[$match[1]] : array('label' => $match[1], 'sections' => array());
		$card = isset($category['sections'][$match[2]]) ? $category['sections'][$match[2]] : '';

		return array(
			'label' => implode(' › ', array_filter(array(lang('Site Settings'), $category['label'], $card), 'strlen')),
			'url'   => pg_settings_link($match[1], $match[2]),
		);

	}

	if ($place === 'search_console.php') {
		return array('label' => lang('Google Search Console'), 'url' => $place);
	}

	return array(
		'label' => lang('System tools') . ' › ' . (isset($tool_labels[$place]) ? $tool_labels[$place] : $place),
		'url'   => $place,
	);

}

/* The rows: the account providers first (what this screen sets up itself),
   then every service of the registry the user may see. */

require_once(PG_FUNCTIONS_DIR . '/includes/fn/google_analytics.php');

// The services' own pages ask more of the Workspace than the facts do.
connections_workspace_viewer($user);

$facts = pg_connections_screen_facts();
$registry = pg_connections_registry();
$group_labels = array('providers' => lang('Account providers'));

foreach (pg_connections_groups() as $group_key => $group_label) {
	$group_labels[$group_key] = lang($group_label);
}

$group_icons = array(
	'providers' => array('person-badge', 'blue'), 'payments' => array('credit-card', 'shop'), 'shipping' => array('truck', 'shop'),
	'marketplaces' => array('shop', 'shop'), 'edocuments' => array('receipt', 'accounting'), 'email' => array('envelope', 'team'),
	'messaging' => array('chat-dots', 'team'), 'storage' => array('cloud-arrow-up', 'blue'), 'signin' => array('box-arrow-in-right', 'system'),
	'calendar' => array('calendar3', 'team'), 'analytics' => array('graph-up', 'reports'), 'maps' => array('geo-alt', 'teal'),
	'ai' => array('stars', 'violet'), 'protection' => array('shield-check', 'system'), 'other' => array('plug', 'gray'), 'mcp' => array('tools', 'violet'),
);

$rows = array();
$provider_uses = array();
$ai_services = pg_ai_connection_services();

foreach ($registry as $id => $service) {

	if (!pg_connections_screen_may_see($service['place'], $open_categories, $tool_labels, $is_manager)) {
		continue;
	}

	// A service whose settings moved onto its page here keeps the gate of
	// the Site Settings card they came from ('found_at').
	if (isset($service['found_at']) && !pg_connections_screen_may_see($service['found_at'], $open_categories, $tool_labels, $is_manager)) {
		continue;
	}

	// A service read from an account provider's accounts keeps that
	// provider's gate (Xero's and QuickBooks' books keep Accounting's).
	if (!pg_connections_screen_service_may_use($service, $tool_labels, $is_manager, $provider_categories)) {
		continue;
	}

	// An AI provider's connection keeps the gate of the assistants' card its
	// key came from.
	if (isset($ai_services[$id]) && empty($open_categories[pg_ai_connection_category()])) {
		continue;
	}

	// Cloudflare's token and zone are an administrator's, as Cloudflare Tools.
	if (($id === 'cloudflare') && ((int) $user['role'] !== 0)) {
		continue;
	}

	// 3D drawings are the site's, with the Workspace or without it.
	if (($id === 'drawing_3d') && !pg_drawing_3d_page_may_open($user)) {
		continue;
	}

	$place = connections_place($service['place'], $category_list, $tool_labels);
	$uses = lang($service['uses']);

	// A product's own name stays, a descriptive one ("Sign in with Google")
	// is translated (pg_connections_screen_name_translated()).
	$name = pg_connections_screen_name($id, $service);

	$rows[$id] = array(
		'kind'   => 'service',
		'name'   => $name,
		'group'  => $service['group'],
		'state'  => pg_connections_screen_state($service, $facts),
		'line'   => $place['label'],
		'uses'   => $uses,
		'url'    => $place['url'],
		'search' => array($name, $service['name'], $group_labels[$service['group']], $uses, $service['uses'], $place['label']),
	);

	if (isset($service['state']['kind']) && ($service['state']['kind'] === 'account')) {
		$provider_uses[$service['state']['provider']][] = $name;
	}

	// Google Analytics' state names its two parts, the tag and the figures'
	// account, as on Site Settings' Visitor tracking card.
	if ($id === 'google_analytics') {
		$ga_two_parts = pg_ga_two_part_state(
			defined('GOOGLE_ANALYTICS') && GOOGLE_ANALYTICS && defined('GOOGLE_ANALYTICS_WEB_PROPERTY_ID') && (pg_ga_tag_id(GOOGLE_ANALYTICS_WEB_PROPERTY_ID) !== ''),
			$rows[$id]['state']
		);
		$rows[$id]['state'] = $ga_two_parts['state'];
		$rows[$id]['pill'] = $ga_two_parts;
	}

	// 3D drawings say more than connected or not: off here, not in the
	// licence, on while nobody draws. Nobody is asked for the list.
	if ($id === 'drawing_3d') {
		$rows[$id]['pill'] = pg_drawing_3d_page_facts()['view'];
		$rows[$id]['state'] = $rows[$id]['pill']['state'];
	}

	// On a hosted or demonstration site the Cloudflare row stays, closed:
	// one muted line, no state, no page.
	if (($id === 'cloudflare') && (pg_cloudflare_row_state(pg_cloudflare_closed(), null) === 'closed')) {
		$rows[$id]['state'] = 'none';
		$rows[$id]['closed'] = lang('Not available on this site: the hosting platform runs its CDN.');
	}

}

// Figma's token is stored with its own state: once Figma refuses it, the
// row needs attention until a new one is saved.
if (isset($rows['figma']) && ($rows['figma']['state'] === 'connected')) {
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/figma.php');

	$figma_connection = pg_figma_connection();

	if ($figma_connection && ($figma_connection['state'] === 'refused')) {
		$rows['figma']['state'] = 'attention';
	}
}

$site_accounts = array();

foreach ($facts['accounts'] as $account) {
	if ($account['user_id'] === 0) {
		$site_accounts[$account['provider']][] = $account;
	}
}

$provider_apps = array();

foreach ($providers as $provider_key => $provider) {

	// A provider set up on its service's own page (listed => false:
	// Paraşüt) is no row of Account providers.
	if (isset($provider['listed']) && ($provider['listed'] === false)) {
		continue;
	}

	$app = pg_connect_app($provider_key);
	$provider_apps[$provider_key] = $app;

	if (pg_connect_app_ready($app)) {
		$app_state = 'ready';
		$app_text = lang('Ready');
	} elseif (is_array($app) && !$app['enabled']) {
		$app_state = 'off';
		$app_text = lang('Off');
	} else {
		$app_state = 'not_set_up';
		$app_text = lang('Not set up');
	}

	$accounts = isset($site_accounts[$provider_key]) ? $site_accounts[$provider_key] : array();

	if (($app_state === 'ready') && connections_app_rejected($accounts)) {
		$app_text = lang(array('string' => 'Rejected by {var:1}', 'vars' => $provider['label']));
	}

	$line = lang('Application') . ': ' . $app_text;

	if ($accounts) {
		$line .= ' · ' . lang(array('string' => '{var:1} connected', 'vars' => pg_format_number(count($accounts), 0)));
	}

	$uses = isset($provider_uses[$provider_key]) ? implode(', ', $provider_uses[$provider_key]) : '';

	$rows['provider_' . $provider_key] = array(
		'kind'     => 'provider',
		'provider' => $provider_key,
		'name'     => $provider['label'],
		'icon'     => $provider['icon'],
		'group'    => 'providers',
		'state'    => pg_connections_screen_provider_state($accounts, $app_state),
		'line'     => $line,
		'uses'     => $uses,
		'search'   => array($provider['label'], $group_labels['providers'], $uses),
	);

}

// A service's own page (connections.php?service=<key>); a key the user may
// not see, or an account provider's, leads back to the list.
$page_id = pg_connections_screen_page_id(isset($_GET['service']) ? $_GET['service'] : null, $rows);

if (isset($_GET['service']) && (($page_id === '') || !empty($rows[$page_id]['closed']))) {
	header('Location: ' . $screen_url);
	exit();
}

// The Site Settings card a lead to this page came from, among the
// categories the user may open: the way back at the page's head, and where
// a Save or a Connect that completes the service returns to.
$back = ($page_id !== '') ? pg_connections_back(pg_connections_back_legacy($_GET, $page_id), $open_category_list) : null;
$back_shell = is_array($back)
	? array(
		'label' => lang(array('string' => 'Back to {var:1}', 'vars' => $back['label'])),
		'url'   => OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/' . pg_settings_link($back['category'], $back['card']),
	)
	: null;

// The seven mail routes are one row on the list, opening Site Settings ›
// E-mail sending; a route's name still finds it, and a route's own page
// stays reachable by its address.
$list_rows = pg_connections_screen_fold_mail($rows, array(
	'kind'   => 'settings',
	'name'   => lang('E-mail sending'),
	'group'  => 'email',
	'line'   => lang('Site Settings') . ' › ' . lang('E-mail') . ' › ' . lang('E-mail sending'),
	'uses'   => '',
	'url'    => pg_settings_link('mail_sending'),
	'search' => array(lang('E-mail sending'), 'E-mail sending', $group_labels['email']),
));

$counts = pg_connections_screen_counts(pg_connections_screen_search($list_rows, $query));
$shown = pg_connections_screen_filter(pg_connections_screen_search($list_rows, $query), $filter);
$order = pg_connections_screen_order($shown, array_keys($group_labels));
$folding = ($query === '') && ($filter === '');

/* An AI provider's page: "Connection details" holds its key for a user
   who may change the assistants, with Remove the key under Status; "Where
   it is used" lists the assistants of the provider, each with the key it
   calls with and, when it keeps one of its own, "Use the connection's
   key". */

function connections_ai_page($page, $id, $name, $provider, $may_manage, $can_seal) {

	$ready = pg_ai_connection_ready($provider);
	$agents_url = pg_settings_link(pg_ai_connection_category(), 'pgset-ws-agents');

	if ($may_manage && in_array('details', $page['cards'], true)) {

		$terms = function_exists('ws_model_provider_terms') ? ws_model_provider_terms($provider) : '';

		$page['details'] = '
		<section class="pg-card p-5 mb-6" id="connections-details" aria-labelledby="connections-page-details">
			<h2 class="pg-title-section mb-1" id="connections-page-details">' . h(lang('Connection details')) . '</h2>
			<p class="pg-card-sub mb-4">' . h(lang(array('string' => 'The {var:1} key every assistant of this provider uses, unless it keeps one of its own.', 'vars' => $name))) . '</p>
			<form method="post" action="connections.php" class="connections-app-form">
				' . get_token_field() . '
				<input type="hidden" name="connections_action" value="ai_save">
				<input type="hidden" name="connections_return" value="' . h($id) . '">
				<div>
					<label class="pg-field-label" for="connections_ai_key">' . h(lang('API key')) . '</label>
					<input type="password" class="pg-input font-monospace" id="connections_ai_key" name="ai_key" value="" maxlength="512" autocomplete="new-password"
						placeholder="' . h($ready ? lang('Stored. Leave empty to keep it.') : '') . '">
					' . (($terms !== '') ? '<div class="pg-field-help">' . h(lang($terms)) . '</div>' : '') . '
				</div>
				<div class="d-flex flex-wrap align-items-center gap-3">
					<button type="submit" name="submit_save" class="pg-button pg-button-sm pg-button-fill"' . ($can_seal ? '' : ' disabled') . '>' . h(lang('Save')) . '</button>
					<button type="submit" name="submit_try" value="1" class="pg-button pg-button-sm pg-button-quiet"' . ($can_seal ? '' : ' disabled') . '>' . h(lang('Save and try')) . '</button>
				</div>
			</form>
		</section>';

		if ($ready) {
			$page['status_extra'] = '
			<div class="mt-4">
				<button type="button" class="pg-button pg-button-sm pg-button-danger connections-action" data-action="ai_remove" data-id="0"
					data-confirm="' . h(lang(array('string' => 'The {var:1} key is removed: the assistants and features without a key of their own stop until it is typed again.', 'vars' => $name))) . '">
					<i class="bi bi-x-circle me-1" aria-hidden="true"></i>' . h(lang('Disconnect')) . '</button>
			</div>';
		}

	}

	$rows = '';

	foreach (pg_ai_connection_users($provider, function_exists('ws_model_agents') ? ws_model_agents() : array()) as $agent) {

		if ($agent['own']) {
			$line = lang('Uses its own key');
			$side = $may_manage && $ready
				? '<button type="button" class="pg-button pg-button-sm pg-button-quiet connections-action" data-action="ai_use_connection" data-id="' . $agent['id'] . '"
					data-confirm="' . h(lang(array('string' => '{var:1} gives up its own key and calls with the connection\'s key.', 'vars' => $agent['name']))) . '">' . h(lang('Use the connection\'s key')) . '</button>'
				: connections_state_pill('connected');
		} else {
			$line = lang('Uses the connection\'s key');
			$side = connections_state_pill($ready ? 'connected' : 'not_connected');
		}

		$rows .= '
				<div class="pg-card-inner-row connections-row">
					<span class="connections-row-main">
						<a class="connections-row-name" href="' . h($agents_url) . '">' . h($agent['name']) . '</a>
						<span class="pg-text-meta d-block">' . h(lang('Workspace assistant')) . ' · ' . h($line) . '</span>
					</span>
					<span class="connections-row-side">' . $side . '</span>
				</div>';

	}

	// OpenAI's connection also serves the voice message transcripts.
	if (($provider === 'openai') && function_exists('ws_voice_schema_ready') && ws_voice_schema_ready() && (ws_voice_config()['service'] === 'openai')) {

		$voice = ws_voice_config();
		$voice_name = lang('Voice message transcripts');

		if ($voice['own_key']) {
			$line = lang('Uses its own key');
			$side = $may_manage && $ready
				? '<button type="button" class="pg-button pg-button-sm pg-button-quiet connections-action" data-action="ai_use_connection" data-id="voice"
					data-confirm="' . h(lang(array('string' => '{var:1} gives up its own key and calls with the connection\'s key.', 'vars' => $voice_name))) . '">' . h(lang('Use the connection\'s key')) . '</button>'
				: connections_state_pill('connected');
		} else {
			$line = lang('Uses the connection\'s key');
			$side = connections_state_pill($ready ? 'connected' : 'not_connected');
		}

		$rows .= '
				<div class="pg-card-inner-row connections-row">
					<span class="connections-row-main">
						<a class="connections-row-name" href="' . h(pg_settings_link(pg_ai_connection_category(), 'pgset-ws-voice')) . '">' . h($voice_name) . '</a>
						<span class="pg-text-meta d-block">' . h($line) . '</span>
					</span>
					<span class="connections-row-side">' . $side . '</span>
				</div>';

	}

	$page['uses'] = ($rows !== '') ? $rows : '
				<a class="pg-card-inner-row connections-row" href="' . h($agents_url) . '">
					<span class="connections-row-main">
						<span class="connections-row-name">' . h(lang('Workspace assistants')) . '</span>
						<span class="pg-text-meta d-block">' . h(lang('No assistant uses it yet.')) . '</span>
					</span>
					<i class="bi bi-chevron-right connections-row-chevron" aria-hidden="true"></i>
				</a>';

	return $page;

}

/* IndexNow's page: "Connection details" holds the key (typed, or
   generated here) for who may open Site Settings › SEO, Status says whether
   the key file is in place and has Disconnect, and "Where it is used" leads
   to the SEO card that shows the connection. */

function connections_indexnow_page($page, $may_manage) {

	$key = defined('INDEXNOW_KEY') ? trim((string) INDEXNOW_KEY) : '';
	$seo_url = pg_settings_link('seo', 'pgset-seo');

	if ($key !== '') {
		$file_ok = pg_indexnow_key_file_ok($key);
		$page['status_extra'] = '
			<div class="mt-4">
				<div class="pg-field-label">' . h(lang('Key file')) . '</div>
				' . ($file_ok
					? '<div class="pg-text-2"><a href="' . h(PATH . $key . '.txt') . '" target="_blank" rel="noopener">' . h($key . '.txt') . '</a></div>'
					: '<div class="alert theme-warning small py-3 mb-0">' . h(lang('The key is set but its key file is missing: save the key again.')) . '</div>') . '
			</div>';
	}

	if ($may_manage && in_array('details', $page['cards'], true)) {

		$page['details'] = '
		<section class="pg-card p-5 mb-6" id="connections-details" aria-labelledby="connections-page-details">
			<h2 class="pg-title-section mb-1" id="connections-page-details">' . h(lang('Connection details')) . '</h2>
			<p class="pg-card-sub mb-4">' . h(lang('The key search engines that support IndexNow check before they take a change. It is written to a file of the site\'s own, so it is no secret.')) . '</p>
			<form method="post" action="connections.php" class="connections-app-form">
				' . get_token_field() . '
				<input type="hidden" name="connections_action" value="indexnow_save">
				<input type="hidden" name="connections_return" value="indexnow">
				<div>
					<label class="pg-field-label" for="indexnow_key">' . h(lang('IndexNow Key')) . '</label>
					<input type="text" class="pg-input font-monospace" id="indexnow_key" name="indexnow_key" value="' . h($key) . '" maxlength="128" autocomplete="off" spellcheck="false">
					<div class="pg-field-help">' . h(lang('8 to 128 letters, digits and dashes. Generate makes a new one and saves it.')) . '
						<a class="pg-link-secondary" href="https://www.indexnow.org/" target="_blank" rel="noopener">' . h(lang('Learn more about IndexNow')) . '</a></div>
				</div>
				<div class="d-flex flex-wrap align-items-center gap-3">
					<button type="submit" name="submit_save" value="1" class="pg-button pg-button-sm pg-button-fill">' . h(lang('Save')) . '</button>
					<button type="submit" name="submit_try" value="1" class="pg-button pg-button-sm pg-button-quiet">' . h(lang('Save and try')) . '</button>
					<button type="submit" name="submit_generate" value="1" class="pg-button pg-button-sm pg-button-quiet"><i class="bi bi-key me-1" aria-hidden="true"></i>' . h(lang('Generate')) . '</button>
				</div>
			</form>
		</section>';

		if ($key !== '') {
			$page['status_extra'] .= '
			<div class="mt-4">
				<button type="button" class="pg-button pg-button-sm pg-button-danger connections-action" data-action="indexnow_remove" data-id="0"
					data-confirm="' . h(lang('The IndexNow key and its key file are removed: search engines are no longer told when the site map changes.')) . '">
					<i class="bi bi-x-circle me-1" aria-hidden="true"></i>' . h(lang('Disconnect')) . '</button>
			</div>';
		}

	}

	$page['uses'] = '
				<a class="pg-card-inner-row connections-row" href="' . h($seo_url) . '">
					<span class="connections-row-main">
						<span class="connections-row-name">' . h(lang('Tells search engines a page changed')) . '</span>
						<span class="pg-text-meta d-block">' . h(lang('Site Settings')) . ' › SEO › ' . h(lang('Search Engine Optimization')) . '</span>
					</span>
					<span class="connections-row-side">' . connections_state_pill(($key !== '') ? 'connected' : 'not_connected') . '</span>
					<i class="bi bi-chevron-right connections-row-chevron" aria-hidden="true"></i>
				</a>';

	return $page;

}

/* Figma's page: "Status" says whose token is stored and whether Figma still
   accepts it, with Disconnect; "Connection details" takes a personal access
   token (sealed, never drawn back) for a manager; "Where it is used" is the
   Figma start of the New design window. No button leaves the site: a
   personal access token needs no application and no return address. */

function connections_figma_page($page, $may_manage, $can_seal, $liveform) {

	require_once(PG_FUNCTIONS_DIR . '/includes/fn/figma.php');

	$connection = pg_figma_connection();
	$refused = $connection && ($connection['state'] === 'refused');

	if (!$connection) {
		$status = '<p class="pg-text-2 mt-4 mb-0">' . h(lang('No access token is stored.')) . '</p>';
	} elseif ($refused) {
		$status = '
			<div class="alert theme-warning small py-3 mt-4 mb-0">
				<strong class="d-block">' . h(lang('Figma no longer accepts the stored token')) . '</strong>
				' . h(lang('It has expired or was removed in Figma. Make a new one in Figma\'s settings and save it here.')) . '
			</div>';
	} else {
		$name = ($connection['name'] !== '') ? lang(array('string' => 'Connected as {var:1}', 'vars' => $connection['name'])) : lang('Connected');
		$status = '
			<div class="d-flex flex-wrap align-items-center gap-3 mt-4">
				<span class="fw-semibold text-break">' . h($name) . '</span>
				<span class="pg-text-meta">' . h(($connection['state'] === 'untried')
					? lang('Not tried yet')
					: lang(array('string' => 'Last tried {var:1}', 'vars' => get_relative_time(array('timestamp' => $connection['tried'], 'format' => 'plain_text'))))) . '</span>
			</div>';
	}

	if ($connection && $may_manage) {
		$status .= '
			<div class="mt-4">
				<button type="button" class="pg-button pg-button-sm pg-button-danger connections-action" data-action="figma_remove" data-id="0"
					data-confirm="' . h(lang('The stored token is removed from this site. Designs already made from Figma files stay. The Figma start is off until a token is saved again. The token stays valid in Figma until it is removed there.')) . '">
					<i class="bi bi-x-circle me-1" aria-hidden="true"></i>' . h(lang('Disconnect')) . '</button>
			</div>';
	}

	$page['status_extra'] = $status;

	if ($may_manage && in_array('details', $page['cards'], true)) {

		$invalid = $liveform->check_field_error('figma_token');

		$page['details'] = '
		<section class="pg-card p-5 mb-6" id="connections-details" aria-labelledby="connections-page-details">
			<h2 class="pg-title-section mb-1" id="connections-page-details">' . h(lang('Connection details')) . '</h2>
			<p class="pg-card-sub mb-4">' . h(lang('The token the New design window reads Figma files with.')) . '</p>
			<form method="post" action="connections.php" class="connections-app-form">
				' . get_token_field() . '
				<input type="hidden" name="connections_action" value="figma_save">
				<input type="hidden" name="connections_return" value="figma">
				<div>
					<label class="pg-field-label" for="figma_token">' . h(lang('Personal access token')) . '</label>
					<input data-pg-secret type="password" class="pg-input font-monospace' . ($invalid ? ' is-invalid' : '') . '" id="figma_token" name="figma_token" value="" maxlength="250" autocomplete="new-password" spellcheck="false"
						placeholder="' . h($connection ? lang('Stored. Leave empty to keep it.') : 'figd_…') . '" aria-describedby="figma_token-help' . ($invalid ? ' figma_token-error' : '') . '">
					' . $liveform->field_feedback('figma_token', 'figma_token-error') . '
					<div class="pg-field-help" id="figma_token-help">' . h(lang('Made in Figma: Settings, Security, "Generate new token". It needs the scope "File content" read only; with "Current user" too, this page says whose token it is. It is stored encrypted and never shown again.')) . '
						<a href="https://www.figma.com/settings" target="_blank" rel="noopener noreferrer">' . h(lang('Open Figma\'s settings')) . ' <i class="bi bi-box-arrow-up-right" aria-hidden="true"></i></a></div>
					<details class="mt-2"><summary class="pg-text-meta">' . h(lang('More')) . '</summary>
						<p class="pg-text-meta mt-2 mb-0">' . h(lang('On a Figma Enterprise plan, a token that also has the scope "Variables" brings the file\'s variables with their names.')) . '</p>
					</details>
				</div>
				<div class="d-flex flex-wrap align-items-center gap-3">
					<button type="submit" name="submit_save" value="1" class="pg-button pg-button-sm pg-button-fill"' . ($can_seal ? '' : ' disabled') . '>' . h(lang('Save')) . '</button>
					<button type="submit" name="submit_try" value="1" class="pg-button pg-button-sm pg-button-quiet"' . ($can_seal ? '' : ' disabled') . '>' . h(lang('Save and try')) . '</button>
				</div>
			</form>
		</section>';

	}

	$use = connections_figma_use_state($connection);

	$page['uses'] = '
				<a class="pg-card-inner-row connections-row" href="view_system_styles.php?start=figma">
					<span class="connections-row-main">
						<span class="connections-row-name">' . h(lang('Page designer: start from a Figma file')) . '</span>
						<span class="pg-text-meta d-block">' . h(lang('Page Design Studio')) . ' › ' . h(lang('New design')) . '</span>
					</span>
					<span class="connections-row-side"><span class="pg-pill pg-tone-' . $use[0] . '">' . h($use[1]) . '</span></span>
					<i class="bi bi-chevron-right connections-row-chevron" aria-hidden="true"></i>
				</a>';

	return $page;

}

// The Figma start's state as a pill: off with no token, paused while Figma
// refuses the stored one, on otherwise.
function connections_figma_use_state($connection) {

	if (!$connection) {
		return array('gray', lang('Off'));
	}

	return ($connection['state'] === 'refused') ? array('amber', lang('Paused')) : array('teal', lang('On'));

}

/* Unsplash's page: "Status" says whether an access key is stored, with
   Disconnect; "Connection details" takes the key for a manager, shown back
   as it is (it is Unsplash's public client id, sent to the browser of people
   who edit images); "Where it is used" is the Artifact Canvas's Import ›
   From Unsplash. A demonstration site takes no key and says why. */

function connections_unsplash_page($page, $may_manage, $liveform) {

	$key = pg_unsplash_key();
	$refusal = pg_unsplash_settings_refusal();

	$status = ($key === '') ? '<p class="pg-text-2 mt-4 mb-0">' . h(lang('No access key is stored.')) . '</p>' : '';

	if (($key !== '') && $may_manage && ($refusal === '')) {
		$status .= '
			<div class="mt-4">
				<button type="button" class="pg-button pg-button-sm pg-button-danger connections-action" data-action="unsplash_remove" data-id="0"
					data-confirm="' . h(lang('The access key is removed from this site. Photos already placed from Unsplash stay. Unsplash leaves the image editor and the picker until a key is saved again.')) . '">
					<i class="bi bi-x-circle me-1" aria-hidden="true"></i>' . h(lang('Disconnect')) . '</button>
			</div>';
	}

	$page['status_extra'] = $status;

	if ($may_manage && in_array('details', $page['cards'], true)) {

		$invalid = $liveform->check_field_error('unsplash_key');
		$typed = $invalid ? (string) $liveform->get_field_value('unsplash_key') : $key;

		if ($refusal !== '') {
			$form = '<div class="alert theme-warning small py-3 mb-0" role="note">' . h($refusal) . '</div>';
		} else {
			$form = '
			<form method="post" action="connections.php" class="connections-app-form">
				' . get_token_field() . '
				<input type="hidden" name="connections_action" value="unsplash_save">
				<input type="hidden" name="connections_return" value="unsplash">
				<div>
					<label class="pg-field-label" for="unsplash_key">' . h(lang('Access key')) . '</label>
					<input type="text" class="pg-input font-monospace' . ($invalid ? ' is-invalid' : '') . '" id="unsplash_key" name="unsplash_key" value="' . h($typed) . '" maxlength="128" autocomplete="off" spellcheck="false"
						aria-describedby="unsplash_key-help' . ($invalid ? ' unsplash_key-error' : '') . '">
					' . $liveform->field_feedback('unsplash_key', 'unsplash_key-error') . '
					<div class="pg-field-help" id="unsplash_key-help">' . h(lang('From your application\'s page at unsplash.com/developers. The key is sent to the browser of people who edit images, so it is not kept secret.')) . '
						<a href="https://unsplash.com/developers" target="_blank" rel="noopener noreferrer">' . h(lang('Open Unsplash\'s developer page')) . ' <i class="bi bi-box-arrow-up-right" aria-hidden="true"></i></a></div>
				</div>
				<div class="d-flex flex-wrap align-items-center gap-3">
					<button type="submit" name="submit_save" value="1" class="pg-button pg-button-sm pg-button-fill">' . h(lang('Save')) . '</button>
				</div>
			</form>';
		}

		$page['details'] = '
		<section class="pg-card p-5 mb-6" id="connections-details" aria-labelledby="connections-page-details">
			<h2 class="pg-title-section mb-1" id="connections-page-details">' . h(lang('Connection details')) . '</h2>
			<p class="pg-card-sub mb-4">' . h(lang('The key the image editor and the picker search Unsplash with.')) . '</p>
			' . $form . '
		</section>';

	}

	$use = ($key !== '') ? array('teal', lang('On')) : array('gray', lang('Off'));

	$page['uses'] = '
				<div class="pg-card-inner-row connections-row">
					<span class="connections-row-main">
						<span class="connections-row-name">' . h(lang('Stock photos in the image editor and the picker')) . '</span>
						<span class="pg-text-meta d-block">' . h(lang('Artifact Canvas')) . ' › ' . h(lang('Import')) . ' › ' . h(lang('From Unsplash')) . '</span>
					</span>
					<span class="connections-row-side"><span class="pg-pill pg-tone-' . $use[0] . '">' . h($use[1]) . '</span></span>
				</div>';

	return $page;

}

/* Cloudflare's page: "Status" names the zone and the day the token was
   saved, with Disconnect; "Connection details" takes the API token in two
   steps for an administrator: the token is checked with Cloudflare, then the
   zone is chosen from those it reads (the one matching the site's host
   chosen already) and Save stores both. The token is sealed and never drawn
   back; an empty box keeps it. "Where it is used" opens Cloudflare Tools. */

function connections_cloudflare_page($page, $may_manage, $liveform) {

	$connection = pg_cloudflare_connection();
	$refusal = pg_cloudflare_settings_refusal();

	if ($connection) {
		$status = '
			<p class="fw-semibold mt-4 mb-0">' . h(lang(array('string' => '{var:1} · token saved on {var:2}', 'vars' => array(
				($connection['zone_name'] !== '') ? $connection['zone_name'] : $connection['zone_id'],
				get_absolute_time(array('timestamp' => $connection['saved'], 'type' => 'date', 'size' => 'long', 'format' => 'plain_text')))))) . '</p>';
	} else {
		$status = '<p class="pg-text-2 mt-4 mb-0">' . h(lang('No API token is stored.')) . '</p>';
	}

	if ($connection && $may_manage && ($refusal === '')) {
		$status .= '
			<div class="mt-4">
				<button type="button" class="pg-button pg-button-sm pg-button-danger connections-action" data-action="cloudflare_remove" data-id="0"
					data-confirm="' . h(lang('The token and the zone are removed from this site. Cloudflare Tools closes and Cloudflare\'s cache is no longer cleared with Pinegrap\'s. The token stays valid at Cloudflare until it is deleted there.')) . '">
					<i class="bi bi-x-circle me-1" aria-hidden="true"></i>' . h(lang('Disconnect')) . '</button>
			</div>';
	}

	$page['status_extra'] = $status;

	if ($may_manage && in_array('details', $page['cards'], true)) {

		$invalid = $liveform->check_field_error('cloudflare_token');
		$checked = (string) $liveform->get_field_value('cloudflare_checked');
		$zones = json_decode((string) $liveform->get_field_value('cloudflare_zones'), true);
		$zones = (($checked !== '') && is_array($zones)) ? $zones : array();

		$help = '
					<div class="pg-field-help" id="cloudflare_token-help">' . h(lang('Create it at Cloudflare › My Profile › API Tokens with: Zone › Zone › Read, Zone › Cache Purge › Purge, Zone › Zone Settings › Edit, Zone › Cache Rules › Edit, Zone › Analytics › Read, Zone › DNS › Edit.')) . '
						<a href="https://dash.cloudflare.com/profile/api-tokens" target="_blank" rel="noopener noreferrer">' . h(lang('Open API Tokens on Cloudflare')) . ' <i class="bi bi-box-arrow-up-right" aria-hidden="true"></i></a></div>';

		if ($refusal !== '') {

			$form = '<div class="alert theme-warning small py-3 mb-0" role="note">' . h($refusal) . '</div>';

		} elseif ($zones) {

			// The second step: the token checked, its zone chosen.
			$chosen = pg_cloudflare_zone_for_host($zones, HOSTNAME_SETTING);
			$options = '';

			foreach ($zones as $zone) {
				$options .= '<option value="' . h($zone['id']) . '"' . (($zone['id'] === $chosen) ? ' selected' : '') . '>' . h($zone['name']) . '</option>';
			}

			$form = '
			<form method="post" action="connections.php" class="connections-app-form">
				' . get_token_field() . '
				<input type="hidden" name="connections_action" value="cloudflare_save">
				<input type="hidden" name="connections_return" value="cloudflare">
				<input type="hidden" name="cloudflare_checked" value="' . h($checked) . '">
				<div>
					<span class="pg-field-label">' . h(lang('API token')) . '</span>
					<input type="password" class="pg-input" value="••••••••••••••••••••••••••••••••" disabled aria-label="' . h(lang('API token')) . '">
				</div>
				<div class="pg-result" role="status"><span class="pg-icon-tile pg-tone-teal" aria-hidden="true"><i class="bi bi-check-lg"></i></span>
					<div><span class="pg-result-title">' . h(lang('Cloudflare knows this token.')) . '</span></div></div>
				<div>
					<label class="pg-field-label" for="cloudflare_zone">' . h(lang('Zone')) . '</label>
					<select class="pg-input" id="cloudflare_zone" name="cloudflare_zone">' . $options . '</select>
				</div>
				<div class="d-flex flex-wrap align-items-center gap-3">
					<button type="submit" name="submit_save" value="1" class="pg-button pg-button-sm pg-button-fill">' . h(lang('Save')) . '</button>
				</div>
			</form>';

		} else {

			// The first step, or a connected site's box: a token typed there
			// is checked and its zone chosen the same way.
			$form = '
			<form method="post" action="connections.php" class="connections-app-form">
				' . get_token_field() . '
				<input type="hidden" name="connections_action" value="' . ($connection ? 'cloudflare_save' : 'cloudflare_check') . '">
				<input type="hidden" name="connections_return" value="cloudflare">
				<div>
					<label class="pg-field-label" for="cloudflare_token">' . h(lang('API token')) . '</label>
					<input data-pg-secret type="password" class="pg-input' . ($invalid ? ' is-invalid' : '') . '" id="cloudflare_token" name="cloudflare_token" value="" maxlength="200" autocomplete="new-password" spellcheck="false"
						' . ($connection ? 'placeholder="' . h(lang('Leave empty to keep the saved token')) . '" ' : '') . 'aria-describedby="cloudflare_token-help' . ($invalid ? ' cloudflare_token-error' : '') . '">
					' . $liveform->field_feedback('cloudflare_token', 'cloudflare_token-error') . $help . '
				</div>
				<div class="d-flex flex-wrap align-items-center gap-3">
					<button type="submit" name="submit_save" value="1" class="pg-button pg-button-sm pg-button-fill">' . h($connection ? lang('Save') : lang('Check the token')) . '</button>
				</div>
			</form>';

		}

		$page['details'] = '
		<section class="pg-card p-5 mb-6" id="connections-details" aria-labelledby="connections-page-details">
			<h2 class="pg-title-section mb-1" id="connections-page-details">' . h(lang('Connection details')) . '</h2>
			<p class="pg-card-sub mb-4">' . h(lang('The token Pinegrap calls Cloudflare with.')) . '</p>
			' . $form . '
		</section>';

	}

	$page['uses'] = '
				<div class="pg-card-inner-row connections-row">
					<span class="connections-row-main">
						<span class="connections-row-name">' . h(lang('Clearing the CDN\'s cache, its cache rule for images and its switches')) . '</span>
						<span class="pg-text-meta d-block">' . h(lang('System tools')) . ' › ' . h(lang('Cloudflare Tools')) . '</span>
					</span>
					<span class="connections-row-side">' . ($connection
						? '<a class="pg-button pg-button-sm pg-button-quiet" href="cloudflare.php">' . h(lang('Open Cloudflare Tools')) . ' <i class="bi bi-arrow-right ms-1" aria-hidden="true"></i></a>'
						: connections_state_pill('not_connected')) . '</span>
				</div>';

	return $page;

}

/* Google Cloud Translation's page: "Connection details" takes the API key
   (sealed, never drawn back) for who may open Site Settings › Languages and
   Translation, Status has Disconnect, and "Where it is used" leads to the
   Translation Engines card and the languages set to the engine. */

function connections_translate_page($page, $may_manage, $can_seal) {

	require_once(PG_FUNCTIONS_DIR . '/includes/fn/translate.php');

	$stored = defined('TRANSLATION_GOOGLE_KEY_ENC') && (TRANSLATION_GOOGLE_KEY_ENC !== '');

	if ($may_manage && in_array('details', $page['cards'], true)) {

		$page['details'] = '
		<section class="pg-card p-5 mb-6" id="connections-details" aria-labelledby="connections-page-details">
			<h2 class="pg-title-section mb-1" id="connections-page-details">' . h(lang('Connection details')) . '</h2>
			<p class="pg-card-sub mb-4">' . h(lang('The key the languages set to Google Cloud Translation are translated with.')) . '</p>
			<form method="post" action="connections.php" class="connections-app-form">
				' . get_token_field() . '
				<input type="hidden" name="connections_action" value="translate_save">
				<input type="hidden" name="connections_return" value="google_translate">
				<div>
					<label class="pg-field-label" for="translation_google_key">' . h(lang('Google Cloud Translation API key')) . '</label>
					<input type="password" class="pg-input font-monospace" id="translation_google_key" name="translation_google_key" value="" maxlength="200" autocomplete="new-password" spellcheck="false"
						placeholder="' . h($stored ? lang('Stored. Leave empty to keep it.') : '') . '">
					<div class="pg-field-help">' . h(lang('Your own key from the Google Cloud console, with the Cloud Translation API enabled on the project. It is stored encrypted and never shown again.')) . '</div>
				</div>
				<div class="d-flex flex-wrap align-items-center gap-3">
					<button type="submit" name="submit_save" value="1" class="pg-button pg-button-sm pg-button-fill"' . ($can_seal ? '' : ' disabled') . '>' . h(lang('Save')) . '</button>
					<button type="submit" name="submit_try" value="1" class="pg-button pg-button-sm pg-button-quiet"' . ($can_seal ? '' : ' disabled') . '>' . h(lang('Save and try')) . '</button>
				</div>
			</form>
		</section>';

		if ($stored) {
			$page['status_extra'] = '
			<div class="mt-4">
				<button type="button" class="pg-button pg-button-sm pg-button-danger connections-action" data-action="translate_remove" data-id="0"
					data-confirm="' . h(lang('The Google Cloud Translation key is removed: the languages set to Google are translated by their fallback engine, or wait, until a key is typed again.')) . '">
					<i class="bi bi-x-circle me-1" aria-hidden="true"></i>' . h(lang('Disconnect')) . '</button>
			</div>';
		}

	}

	// The languages whose engine or fallback is Google.
	$languages = array();

	foreach (pg_tr_languages(false) as $code => $row) {
		if (($row['engine'] === 'google') || ($row['fallback_engine'] === 'google')) {
			$languages[] = ((string) $row['label'] !== '') ? $row['label'] . ' (' . $code . ')' : $code;
		}
	}

	$page['uses'] = '
				<a class="pg-card-inner-row connections-row" href="' . h(pg_settings_link('languages', 'pgset-translation-engines')) . '">
					<span class="connections-row-main">
						<span class="connections-row-name">' . h(lang('Translating pages and texts')) . '</span>
						<span class="pg-text-meta d-block">' . h(lang('Site Settings')) . ' › ' . h(lang('Languages and Translation')) . ' › ' . h(lang('Translation engines')) . '</span>
						<span class="pg-text-meta d-block">' . h($languages ? implode(', ', $languages) : lang('No language is set to it yet.')) . '</span>
					</span>
					<span class="connections-row-side">' . connections_state_pill($stored ? 'connected' : 'not_connected') . '</span>
					<i class="bi bi-chevron-right connections-row-chevron" aria-hidden="true"></i>
				</a>';

	return $page;

}

/* Sign in with Apple's page: "Connection details" holds the application the
   Accounts and sign-in card held (the Services ID, the Team ID, the Key ID
   and the .p8 key, never drawn back), for who may open that category;
   Status has Disconnect while one is stored; "Where it is used" leads to
   the card's switch, which stays there. */

function connections_signin_apple_page($page, $may_manage, $can_seal) {

	$provider = pg_connect_provider('apple');
	$app = pg_signin_schema_ready() ? pg_connect_app('apple') : null;
	$ready = is_array($provider) && pg_signin_app_ready($provider, $app);

	if ($may_manage && is_array($provider) && in_array('details', $page['cards'], true)) {

		$option = function ($name) use ($app) {
			return (is_array($app) && isset($app['options'][$name])) ? (string) $app['options'][$name] : '';
		};

		$steps = '';

		foreach ($provider['setup'] as $step) {
			$steps .= '<li>' . h($step) . '</li>';
		}

		$key_stored = is_array($app) && $app['secret_stored'];

		$page['details'] = '
		<section class="pg-card p-5 mb-6" id="connections-details" aria-labelledby="connections-page-details">
			<h2 class="pg-title-section mb-1" id="connections-page-details">' . h(lang('Connection details')) . '</h2>
			<p class="pg-card-sub mb-4">' . h(lang('The Apple application visitors sign in through. Whether the button is shown is switched in Site Settings › Accounts and sign-in.')) . '</p>
			' . ($ready ? '' : '<div class="alert theme-warning py-3 small mb-4">' . h(lang('Fill in the Services ID, the Team ID, the Key ID and the private key. Until then the button stays hidden.')) . '</div>') . '
			<ol class="pg-text-meta ps-5 mb-4">' . $steps . '</ol>
			<form method="post" action="connections.php" class="connections-app-form">
				' . get_token_field() . '
				<input type="hidden" name="connections_action" value="apple_save">
				<div>
					<label class="pg-field-label" for="signin_apple_redirect">' . h(lang('Return URL (add this to the Services ID)')) . '</label>
					<input type="text" class="pg-input font-monospace" id="signin_apple_redirect" readonly onclick="this.select()" value="' . h(pg_signin_redirect_uri('apple')) . '">
				</div>
				<div>
					<label class="pg-field-label" for="apple_client_id">' . h(lang('Services ID')) . '</label>
					<input type="text" class="pg-input" id="apple_client_id" name="apple_client_id" value="' . h(is_array($app) ? $app['client_id'] : '') . '" maxlength="255" autocomplete="off" spellcheck="false" placeholder="com.example.signin">
				</div>
				<div>
					<label class="pg-field-label" for="apple_team_id">' . h(lang('Team ID')) . '</label>
					<input type="text" class="pg-input font-monospace" id="apple_team_id" name="apple_team_id" value="' . h($option('team_id')) . '" maxlength="10" autocomplete="off" spellcheck="false">
					<div class="pg-field-help">' . h($provider['options']['team_id']['help']) . '</div>
				</div>
				<div>
					<label class="pg-field-label" for="apple_key_id">' . h(lang('Key ID')) . '</label>
					<input type="text" class="pg-input font-monospace" id="apple_key_id" name="apple_key_id" value="' . h($option('key_id')) . '" maxlength="10" autocomplete="off" spellcheck="false">
					<div class="pg-field-help">' . h($provider['options']['key_id']['help']) . '</div>
				</div>
				<div>
					<label class="pg-field-label" for="apple_private_key">' . h(lang('Private key (.p8)')) . '</label>
					<textarea data-pg-secret class="pg-input font-monospace" id="apple_private_key" name="apple_private_key" rows="4" autocomplete="off" spellcheck="false" data-lpignore="true" data-1p-ignore="true"
						placeholder="' . h($key_stored ? lang('Stored. Leave empty to keep it.') : '-----BEGIN PRIVATE KEY-----') . '"></textarea>
					<div class="pg-field-help">' . h(lang('Kept encrypted with the site\'s key and never shown again.')) . '</div>
				</div>
				<div class="d-flex flex-wrap align-items-center gap-3">
					<button type="submit" class="pg-button pg-button-sm pg-button-fill"' . ($can_seal ? '' : ' disabled') . '>' . h(lang('Save')) . '</button>
					<a class="pg-button pg-button-sm pg-button-quiet" href="' . h($provider['console_url']) . '" target="_blank" rel="noopener">
						<i class="bi bi-box-arrow-up-right me-1" aria-hidden="true"></i>' . h(lang(array('string' => 'Open the {var:1} console', 'vars' => 'Apple'))) . '</a>
				</div>
			</form>
		</section>';

		if (is_array($app)) {
			$page['status_extra'] = '
			<div class="mt-4">
				<button type="button" class="pg-button pg-button-sm pg-button-danger connections-action" data-action="apple_remove" data-id="0"
					data-confirm="' . h(lang('The Sign in with Apple application is removed: the Apple button stays hidden until one is set up again. Accounts that signed in with Apple keep their other ways in.')) . '">
					<i class="bi bi-x-circle me-1" aria-hidden="true"></i>' . h(lang('Disconnect')) . '</button>
			</div>';
		}

	}

	$switched_on = in_array('apple', pg_signin_switched_on(), true);

	$page['uses'] = '
				<a class="pg-card-inner-row connections-row" href="' . h(pg_settings_link('security', 'pgset-signin')) . '">
					<span class="connections-row-main">
						<span class="connections-row-name">' . h(lang('Visitors sign in with Apple')) . '</span>
						<span class="pg-text-meta d-block">' . h(lang('Site Settings')) . ' › ' . h(lang('Accounts and sign-in')) . ' › ' . h(lang('Sign in with Google, Microsoft and Apple')) . '</span>
						<span class="pg-text-meta d-block">' . h($switched_on ? lang('The button is switched on.') : lang('The button is switched off.')) . '</span>
					</span>
					<span class="connections-row-side">' . connections_state_pill($ready ? 'connected' : 'not_connected') . '</span>
					<i class="bi bi-chevron-right connections-row-chevron" aria-hidden="true"></i>
				</a>';

	return $page;

}

/* The "Where it is used" row of a payment service that still charges running
   subscriptions: they stay with the service that keeps their card when
   another gateway takes the cards, so its keys are still needed. */

function connections_subscriptions_use_row($running, $connected) {

	if ((int) $running <= 0) {
		return '';
	}

	return '
				<a class="pg-card-inner-row connections-row" href="view_subscriptions.php">
					<span class="connections-row-main">
						<span class="connections-row-name">' . h(lang('Subscriptions')) . '</span>
						<span class="pg-text-meta d-block">' . h(lang(array('string' => 'Running subscriptions whose cards it keeps and charges: {var:1}.', 'vars' => pg_format_number((int) $running, 0)))) . '</span>
					</span>
					<span class="connections-row-side">' . connections_state_pill($connected ? 'connected' : 'not_connected') . '</span>
					<i class="bi bi-chevron-right connections-row-chevron" aria-hidden="true"></i>
				</a>';

}

/* A card gateway's page (iyzico, Stripe (classic), PayPal Payflow Pro,
   PayPal Payments Pro, Authorize.Net, ClearCommerce, First Data, Sage):
   "Connection details" holds the keys the Payment Methods card held (a
   secret never drawn back), for who may open Site Settings › Ecommerce;
   Status has Disconnect while any key is stored; "Where it is used" leads
   to the card, where the gateway, its Mode and Transaction Type are chosen. */

function connections_gateway_page($page, $id, $may_manage) {

	$definitions = pg_payment_gateway_connections();
	$definition = $definitions[$id];
	$stored = pg_payment_gateway_connection_stored();
	$connected = pg_payment_gateway_connected($definition, $stored);
	$active = defined('ECOMMERCE_PAYMENT_GATEWAY') && (ECOMMERCE_PAYMENT_GATEWAY === $definition['gateway'])
		&& defined('ECOMMERCE_CREDIT_DEBIT_CARD') && ECOMMERCE_CREDIT_DEBIT_CARD;
	$driver = pg_payment_driver_for_gateway($definition['gateway']);
	$running = $may_manage ? pg_subscription_driver_running($driver) : 0;

	if ($may_manage && in_array('details', $page['cards'], true)) {

		$fields = '';

		foreach ($definition['fields'] as $column => $field) {

			$value = isset($stored[$column]) ? (string) $stored[$column] : '';
			$help = isset($field['help']) ? '<div class="pg-field-help">' . h($field['help']) . '</div>' : '';

			if ($field['kind'] === 'pem') {

				$options = '<option value="">-' . h(lang('None')) . '-</option>';
				$matched = ($value === '');
				$pem_files = db_items("SELECT name FROM files WHERE type = 'pem' ORDER BY name");

				foreach ((is_array($pem_files) ? $pem_files : array()) as $pem_file) {
					$matched = $matched || ($pem_file['name'] === $value);
					$options .= '<option value="' . h($pem_file['name']) . '"' . (($pem_file['name'] === $value) ? ' selected="selected"' : '') . '>' . h($pem_file['name']) . '</option>';
				}

				// A stored name no PEM file carries any more stays chosen,
				// marked, so a save does not silently clear it.
				if (!$matched) {
					$options .= pg_stored_file_option($value, pg_stored_file_exists($value));
				}

				$input = '<select class="pg-input" id="' . h($column) . '" name="' . h($column) . '" data-pg-combobox>' . $options . '</select>';
				$help = '<div class="pg-field-help">' . h(lang('The certificate file First Data gave you, uploaded to Files.')) . '</div>';

			} elseif ($field['kind'] === 'text') {

				$input = '<input type="text" class="pg-input font-monospace" id="' . h($column) . '" name="' . h($column) . '" value="' . h($value) . '" maxlength="' . (int) $field['width'] . '" autocomplete="off" spellcheck="false">';

			} else {

				$input = '<input type="password" class="pg-input font-monospace" id="' . h($column) . '" name="' . h($column) . '" value="" maxlength="' . (int) $field['width'] . '" autocomplete="new-password" spellcheck="false"'
					. (($value !== '') ? ' placeholder="' . h(lang('Stored. Leave empty to keep it.')) . '"' : '') . '>';

			}

			$fields .= '
				<div>
					<label class="pg-field-label" for="' . h($column) . '">' . h($field['label']) . '</label>
					' . $input . '
					' . $help . '
				</div>';

		}

		$page['details'] = '
		<section class="pg-card p-5 mb-6" id="connections-details" aria-labelledby="connections-page-details">
			<h2 class="pg-title-section mb-1" id="connections-page-details">' . h(lang('Connection details')) . '</h2>
			<p class="pg-card-sub mb-4">' . h(lang(array('string' => 'The site\'s {var:1} keys. Which gateway takes cards, its Mode and Transaction Type are chosen on the Payment Methods card of Site Settings › Ecommerce.', 'vars' => $definition['label']))) . '</p>
			<form method="post" action="connections.php" class="connections-app-form">
				' . get_token_field() . '
				<input type="hidden" name="connections_action" value="gateway_save">
				<input type="hidden" name="connections_return" value="' . h($id) . '">
				' . $fields . '
				<div class="d-flex flex-wrap align-items-center gap-3">
					<button type="submit" class="pg-button pg-button-sm pg-button-fill">' . h(lang('Save')) . '</button>
				</div>
			</form>
		</section>';

		if (pg_payment_gateway_stored($definition, $stored)) {
			$page['status_extra'] = '
			<div class="mt-4">
				<button type="button" class="pg-button pg-button-sm pg-button-danger connections-action" data-action="gateway_remove" data-id="0"
					data-confirm="' . h($active
						? lang(array('string' => 'The {var:1} keys are removed from this site: card payments stop at checkout until they are entered again or another gateway is chosen.', 'vars' => $definition['label']))
						: lang(array('string' => 'The {var:1} keys are removed from this site.', 'vars' => $definition['label'])))
						. h(pg_connections_disconnect_leftovers($running, ($driver !== '') && pg_payment_can($driver, 'refund'))) . '">
					<i class="bi bi-x-circle me-1" aria-hidden="true"></i>' . h(lang('Disconnect')) . '</button>
			</div>';
		}

	}

	$page['uses'] = '
				<a class="pg-card-inner-row connections-row" href="' . h(pg_settings_link('commerce', 'pgset-payments')) . '">
					<span class="connections-row-main">
						<span class="connections-row-name">' . h(lang('Card payments at checkout')) . '</span>
						<span class="pg-text-meta d-block">' . h(lang('Site Settings')) . ' › ' . h(lang('Ecommerce')) . ' › ' . h(lang('Payment Methods')) . '</span>
						<span class="pg-text-meta d-block">' . h($active ? lang('It takes the card payments now.') : lang('Another gateway, or none, takes the card payments now.')) . '</span>
					</span>
					<span class="connections-row-side">' . connections_payment_use_pill($connected, $active) . '</span>
					<i class="bi bi-chevron-right connections-row-chevron" aria-hidden="true"></i>
				</a>' . (($id === 'iyzico') ? connections_pay_with_iyzico_use_row($connected) : '') . connections_subscriptions_use_row($running, $connected);

	return $page;

}

/* Pay with iyzico under iyzico's "Where it is used": it pays with the same
   keys, and needs no chosen gateway. */

function connections_pay_with_iyzico_use_row($connected) {

	$active = pg_payment_builtin_offered('Pay With Iyzico', null, false);

	return '
				<a class="pg-card-inner-row connections-row" href="' . h(pg_settings_link('commerce', 'pgset-payments')) . '">
					<span class="connections-row-main">
						<span class="connections-row-name">' . h(lang('Pay with iyzico')) . '</span>
						<span class="pg-text-meta d-block">' . h(lang('Site Settings')) . ' › ' . h(lang('Ecommerce')) . ' › ' . h(lang('Payment Methods')) . '</span>
						<span class="pg-text-meta d-block">' . h(connections_method_use_line($active, $connected, 'Pay With Iyzico')) . '</span>
					</span>
					<span class="connections-row-side">' . connections_payment_use_pill($connected, $active) . '</span>
					<i class="bi bi-chevron-right connections-row-chevron" aria-hidden="true"></i>
				</a>';

}

/* The help under a payment driver's Webhook Address: the driver's own steps,
   the events to tick and a link that opens its form with them, or the one
   general line. */

function connections_driver_webhook_help($definition, $webhook) {

	if (($webhook['steps'] === '') && !$webhook['events']) {
		return '<div class="pg-field-help">' . h(lang(array('string' => 'Add this address as a webhook endpoint in your {var:1} account.', 'vars' => $definition['label']))) . '</div>';
	}

	$html = ($webhook['steps'] !== '') ? '<div class="pg-field-help">' . h($webhook['steps']) . '</div>' : '';

	if ($webhook['events']) {
		$events = array();

		foreach ($webhook['events'] as $event) {
			$events[] = '<code>' . h($event) . '</code>';
		}

		$html .= '<div class="pg-field-help">' . lang(array('string' => 'Events to tick: {var:1}', 'vars' => array(implode(', ', $events)))) . '</div>';
	}

	if ($webhook['link'] !== null) {
		$html .= '<div class="pg-field-help"><a href="' . h($webhook['link']['url']) . '" target="_blank" rel="noopener">' . h($webhook['link']['label']) . '<i class="bi bi-box-arrow-up-right ms-1" aria-hidden="true"></i></a></div>';
	}

	if ($webhook['existing'] !== '') {
		$html .= '<div class="pg-field-help">' . h($webhook['existing']) . '</div>';
	}

	return $html;

}

/* The state of one use of a payment service's keys: a row of "Where it is
   used". */

function connections_payment_use_pill($connected, $active) {

	return connections_state_pill(pg_payment_uses_state(array(array('keys' => $connected, 'on' => $active))));

}

/* The next step after a payment service's keys were saved, following the
   notice: '' while they are in use or not complete. */

function connections_payment_saved_next($page, $only = '') {

	$next = pg_payment_uses_next(pg_payment_connection_uses($page), function ($card, $place) {
		return '<a class="alert-link" href="' . h(pg_settings_link('commerce', $card)) . '">' . h($place) . '</a>';
	}, $only);

	return $next ? ' ' . implode(' ', $next) : '';

}

/* The same on the service's page, under its status. */

function connections_payment_status_next($page) {

	$html = '';

	$next = pg_payment_uses_next(pg_payment_connection_uses($page), function ($card, $place) {
		return '<a href="' . h(pg_settings_link('commerce', $card)) . '">' . h($place) . '</a>';
	});

	foreach ($next as $line) {
		$html .= '
			<p class="pg-text-2 mt-4 mb-0">' . $line . '</p>';
	}

	return $html;

}

/* What "Where it is used" says of a payment method: whether buyers see it at
   checkout, which the switch alone does not tell (pg_payment_method_pages()).
   The pages are read only when the answer hangs on them. */

function connections_method_use_line($active, $connected, $method) {

	require_once(PG_FUNCTIONS_DIR . '/includes/fn/payment_method_pages.php');

	$pages = ($active && $connected) ? pg_payment_method_pages($method) : array('drawn' => array(), 'left_out' => array());

	return pg_payment_method_use_line($active, $connected, $pages, $method);

}

/* A payment driver's page (Stripe, PayPal, PayTR): "Connection details"
   holds the keys the Payment Methods card held (a secret never drawn back)
   with where to find them and the webhook address, for who may open Site
   Settings › Ecommerce; Status has Disconnect while any key is stored;
   "Where it is used" leads to the card, where Stripe is chosen, PayPal
   Checkout and PayTR are switched on, and their Mode is set. */

function connections_driver_page($page, $id, $may_manage) {

	$definition = pg_payment_driver($id);
	$fields = pg_payment_fields($id);
	$settings = pg_payment_settings($id);
	$card = ($definition['kind'] === 'card');
	$active = $card
		? (defined('ECOMMERCE_CREDIT_DEBIT_CARD') && ECOMMERCE_CREDIT_DEBIT_CARD && defined('ECOMMERCE_PAYMENT_GATEWAY') && (ECOMMERCE_PAYMENT_GATEWAY === $definition['gateway']))
		: $settings['enabled'];
	$connected = pg_payment_driver_keys_complete($fields, $settings);
	$running = $may_manage ? pg_subscription_driver_running($id) : 0;

	if ($may_manage && in_array('details', $page['cards'], true)) {

		$lines = '';

		if (!$settings['readable']) {
			$lines .= '
				<div class="alert theme-warning small py-3 mb-4">' . h(lang(array('string' => 'The stored keys of {var:1} cannot be read with this site\'s encryption key. Enter them again.', 'vars' => $definition['label']))) . '</div>';
		}

		// A driver may give its own pages (Stripe: API keys and Webhooks, for
		// the mode of the saved keys) in place of the one portal link.
		$guide = pg_payment_driver_guide($id, $settings);

		if ($guide['portals']) {
			$links = array();

			foreach ($guide['portals'] as $portal) {
				$links[] = '<a href="' . h($portal['url']) . '" target="_blank" rel="noopener">' . h($portal['label']) . '</a>';
			}

			$lines .= '
				<p class="pg-text-meta mb-4">' . lang(array('string' => 'In your {var:1} account: {var:2}.', 'vars' => array(h($definition['label']), implode(' · ', $links)))) . (($guide['note'] !== '') ? ' ' . h($guide['note']) : '') . '</p>';
		} elseif ($definition['portal'] !== '') {
			$lines .= '
				<p class="pg-text-meta mb-4">' . lang(array('string' => 'The keys are in your {var:1} account.', 'vars' => array('<a href="' . h($definition['portal']) . '" target="_blank" rel="noopener">' . h($definition['label']) . '</a>'))) . '</p>';
		}

		// A service that sends its own messages needs this site's address
		// entered on its side; it is copied from here.
		if (pg_payment_can($id, 'notify')) {
			$lines .= '
				<div class="mb-4">
					<label class="pg-field-label" for="connections-driver-callback">' . h(lang('Webhook Address')) . '</label>
					<input type="text" class="pg-input font-monospace" id="connections-driver-callback" value="' . h(pg_payment_callback_url($id)) . '" readonly>
					' . connections_driver_webhook_help($definition, $guide['webhook']) . '
				</div>';
		}

		$inputs = '';

		foreach (pg_payment_fields_part($fields, 'keys') as $field) {

			$input_id = pg_payment_input_name($id, $field['name']);
			$help = ($field['help'] !== '') ? '<div class="pg-field-help">' . h($field['help']) . '</div>' : '';

			if ($field['type'] === 'secret') {
				$input = '<input type="password" class="pg-input font-monospace" id="' . h($input_id) . '" name="' . h($input_id) . '" value="" maxlength="' . (int) $field['max_length'] . '" autocomplete="new-password" spellcheck="false"'
					. (isset($settings['secrets'][$field['name']]) ? ' placeholder="' . h(lang('Stored. Leave empty to keep it.')) . '"' : '') . '>';
			} else {
				$value = isset($settings['values'][$field['name']]) ? $settings['values'][$field['name']] : $field['default'];
				$input = '<input type="text" class="pg-input font-monospace" id="' . h($input_id) . '" name="' . h($input_id) . '" value="' . h($value) . '" maxlength="' . (int) $field['max_length'] . '" autocomplete="off" spellcheck="false">';
			}

			$inputs .= '
				<div>
					<label class="pg-field-label" for="' . h($input_id) . '">' . h($field['label']) . '</label>
					' . $input . '
					' . $help . '
				</div>';

		}

		$page['details'] = '
		<section class="pg-card p-5 mb-6" id="connections-details" aria-labelledby="connections-page-details">
			<h2 class="pg-title-section mb-1" id="connections-page-details">' . h(lang('Connection details')) . '</h2>
			<p class="pg-card-sub mb-4">' . h($card
				? lang(array('string' => 'The site\'s {var:1} keys. Which gateway takes cards, and its Transaction Type, are chosen on the Payment Methods card of Site Settings › Ecommerce.', 'vars' => $definition['label']))
				: lang(array('string' => 'The site\'s {var:1} keys. Whether it is offered at checkout, and its Mode, are set on the Payment Methods card of Site Settings › Ecommerce.', 'vars' => $definition['label']))) . '</p>
			' . $lines . '
			<form method="post" action="connections.php" class="connections-app-form">
				' . get_token_field() . '
				<input type="hidden" name="connections_action" value="driver_save">
				<input type="hidden" name="connections_return" value="' . h($id) . '">
				' . $inputs . '
				<div class="d-flex flex-wrap align-items-center gap-3">
					<button type="submit" class="pg-button pg-button-sm pg-button-fill">' . h(lang('Save')) . '</button>
				</div>
			</form>
		</section>';

		if (pg_payment_driver_keys_stored($fields, $settings)) {
			$page['status_extra'] = '
			<div class="mt-4">
				<button type="button" class="pg-button pg-button-sm pg-button-danger connections-action" data-action="driver_remove" data-id="0"
					data-confirm="' . h($active
						? ($card
							? lang(array('string' => 'The {var:1} keys are removed from this site: card payments stop at checkout until they are entered again or another gateway is chosen.', 'vars' => $definition['label']))
							: lang(array('string' => 'The {var:1} keys are removed from this site: it is no longer offered at checkout until they are entered again.', 'vars' => $definition['label'])))
						: lang(array('string' => 'The {var:1} keys are removed from this site.', 'vars' => $definition['label'])))
						. h(pg_connections_disconnect_leftovers($running, pg_payment_can($id, 'refund'))) . '">
					<i class="bi bi-x-circle me-1" aria-hidden="true"></i>' . h(lang(array('string' => 'Disconnect {var:1}', 'vars' => $definition['label']))) . '</button>
			</div>';
		}

	}

	if ($card) {
		$use_name = lang('Card payments at checkout');
		$use_line = $active ? lang('It takes the card payments now.') : lang('Another gateway, or none, takes the card payments now.');
	} else {
		$use_name = $definition['label'];
		$use_line = connections_method_use_line($active, $connected, $definition['method']);
	}

	$page['uses'] = '
				<a class="pg-card-inner-row connections-row" href="' . h(pg_settings_link('commerce', 'pgset-payments')) . '">
					<span class="connections-row-main">
						<span class="connections-row-name">' . h($use_name) . '</span>
						<span class="pg-text-meta d-block">' . h(lang('Site Settings')) . ' › ' . h(lang('Ecommerce')) . ' › ' . h(lang('Payment Methods')) . '</span>
						<span class="pg-text-meta d-block">' . h($use_line) . '</span>
					</span>
					<span class="connections-row-side">' . connections_payment_use_pill($connected, $active) . '</span>
					<i class="bi bi-chevron-right connections-row-chevron" aria-hidden="true"></i>
				</a>' . connections_subscriptions_use_row($running, $connected);

	return $page;

}

/* PayPal Express Checkout's keys on PayPal's page, below PayPal Checkout's,
   or Givex's on its own: the keys the card held in config columns (a secret
   never drawn back), for who may open Site Settings › Ecommerce; Disconnect
   in Status while any key is stored; a row under "Where it is used" leading
   to the card that switches it on. */

function connections_method_page($page, $id, $may_manage) {

	$definitions = pg_payment_method_connections();
	$definition = $definitions[$id];
	$stored = pg_payment_method_connection_stored();
	$connected = pg_payment_gateway_connected($definition, $stored);
	$active = !empty($stored[$definition['switch']]);
	$beside = ($page['details'] !== '');

	if ($may_manage && in_array('details', $page['cards'], true)) {

		$fields = '';

		foreach ($definition['fields'] as $column => $field) {

			$value = isset($stored[$column]) ? (string) $stored[$column] : '';

			if ($field['kind'] === 'text') {
				$input = '<input type="text" class="pg-input font-monospace" id="' . h($column) . '" name="' . h($column) . '" value="' . h($value) . '" maxlength="' . (int) $field['width'] . '" autocomplete="off" spellcheck="false">';
			} else {
				$input = '<input type="password" class="pg-input font-monospace" id="' . h($column) . '" name="' . h($column) . '" value="" maxlength="' . (int) $field['width'] . '" autocomplete="new-password" spellcheck="false"'
					. (($value !== '') ? ' placeholder="' . h(lang('Stored. Leave empty to keep it.')) . '"' : '') . '>';
			}

			$fields .= '
				<div>
					<label class="pg-field-label" for="' . h($column) . '">' . h($field['label']) . '</label>
					' . $input . '
				</div>';

		}

		$section = $beside ? 'connections-details-' . $id : 'connections-details';

		$page['details'] .= '
		<section class="pg-card p-5 mb-6" id="' . h($section) . '" aria-labelledby="' . h($section) . '-title">
			<h2 class="pg-title-section mb-1" id="' . h($section) . '-title">' . h($beside ? $definition['label'] : lang('Connection details')) . '</h2>
			<p class="pg-card-sub mb-4">' . h(($id === 'givex')
				? lang('The site\'s Givex account. Whether Givex cards are accepted is set on the Gift cards row of Site Settings › Ecommerce.')
				: lang(array('string' => 'The site\'s {var:1} keys. Whether it is offered at checkout, its Transaction Type and Mode are set on the Payment Methods card of Site Settings › Ecommerce.', 'vars' => $definition['label']))) . '</p>
			<form method="post" action="connections.php" class="connections-app-form">
				' . get_token_field() . '
				<input type="hidden" name="connections_action" value="method_save">
				<input type="hidden" name="connections_return" value="' . h($definition['page']) . '">
				' . $fields . '
				<div class="d-flex flex-wrap align-items-center gap-3">
					<button type="submit" class="pg-button pg-button-sm pg-button-fill">' . h(lang('Save')) . '</button>
				</div>
			</form>
		</section>';

		if (pg_payment_gateway_stored($definition, $stored)) {
			$page['status_extra'] .= '
			<div class="mt-4">
				<button type="button" class="pg-button pg-button-sm pg-button-danger connections-action" data-action="method_remove" data-id="0"
					data-confirm="' . h($active
						? lang(array('string' => 'The {var:1} keys are removed from this site: it is no longer offered at checkout until they are entered again.', 'vars' => $definition['label']))
						: lang(array('string' => 'The {var:1} keys are removed from this site.', 'vars' => $definition['label']))) . '">
					<i class="bi bi-x-circle me-1" aria-hidden="true"></i>' . h(lang(array('string' => 'Disconnect {var:1}', 'vars' => $definition['label']))) . '</button>
			</div>';
		}

	}

	$card_name = ($definition['card'] === 'pgset-giftcards') ? lang('Gift cards') : lang('Payment Methods');

	$page['uses'] .= '
				<a class="pg-card-inner-row connections-row" href="' . h(pg_settings_link('commerce', $definition['card'])) . '">
					<span class="connections-row-main">
						<span class="connections-row-name">' . h(($id === 'givex') ? lang('Gift cards at checkout') : $definition['label']) . '</span>
						<span class="pg-text-meta d-block">' . h(lang('Site Settings')) . ' › ' . h(lang('Ecommerce')) . ' › ' . h($card_name) . '</span>
						<span class="pg-text-meta d-block">' . h(connections_method_use_line($active, $connected, ($id === 'givex') ? 'Givex' : 'PayPal Express Checkout')) . '</span>
					</span>
					<span class="connections-row-side">' . connections_payment_use_pill($connected, $active) . '</span>
					<i class="bi bi-chevron-right connections-row-chevron" aria-hidden="true"></i>
				</a>';

	return $page;

}

/* A carrier label service's page (Geliver, Basit Kargo, Kargonomi, Aras
   Kargo, Shippo, Sendcloud): "Connection details" holds the keys the
   Shipping card held (a secret never drawn back), with Save and try where
   the service has a connection test, for who may open Site Settings ›
   Ecommerce; Status has Disconnect while any key is stored; "Where it is
   used" leads to the card, where it is switched on and its other choices
   are set. */

function connections_label_page($page, $id, $may_manage) {

	$definition = pg_label_driver($id);
	$fields = pg_label_fields($id);
	$settings = pg_label_settings($id);
	$can_seal = pg_connect_can_seal();

	if ($may_manage && in_array('details', $page['cards'], true)) {

		$lines = '';

		if (!$can_seal) {
			$lines .= '
				<div class="alert theme-warning small py-3 mb-4">' . h(lang('This site has no encryption key, so it cannot keep the keys of a carrier label service.')) . '</div>';
		} elseif (!$settings['readable']) {
			$lines .= '
				<div class="alert theme-warning small py-3 mb-4">' . h(lang(array('string' => 'The stored keys of {var:1} cannot be read with this site\'s encryption key. Enter them again.', 'vars' => $definition['label']))) . '</div>';
		}

		if ($definition['portal'] !== '') {
			$lines .= '
				<p class="pg-text-meta mb-4">' . lang(array('string' => 'The keys are in your {var:1} account.', 'vars' => array('<a href="' . h($definition['portal']) . '" target="_blank" rel="noopener">' . h($definition['label']) . '</a>'))) . '</p>';
		}

		$inputs = '';

		foreach (pg_label_fields_part($fields, 'keys') as $field) {

			$input_id = pg_label_input_name($id, $field['name']);
			$help = ($field['help'] !== '') ? '<div class="pg-field-help">' . h($field['help']) . '</div>' : '';

			if ($field['type'] === 'secret') {
				$input = '<input type="password" class="pg-input font-monospace" id="' . h($input_id) . '" name="' . h($input_id) . '" value="" maxlength="' . (int) $field['max_length'] . '" autocomplete="new-password" spellcheck="false"'
					. (isset($settings['secrets'][$field['name']]) ? ' placeholder="' . h(lang('Stored. Leave empty to keep it.')) . '"' : '') . '>';
			} else {
				$value = isset($settings['values'][$field['name']]) ? $settings['values'][$field['name']] : $field['default'];
				$input = '<input type="text" class="pg-input font-monospace" id="' . h($input_id) . '" name="' . h($input_id) . '" value="' . h($value) . '" maxlength="' . (int) $field['max_length'] . '" autocomplete="off" spellcheck="false">';
			}

			$inputs .= '
				<div>
					<label class="pg-field-label" for="' . h($input_id) . '">' . h($field['label']) . '</label>
					' . $input . '
					' . $help . '
				</div>';

		}

		$page['details'] = '
		<section class="pg-card p-5 mb-6" id="connections-details" aria-labelledby="connections-page-details">
			<h2 class="pg-title-section mb-1" id="connections-page-details">' . h(lang('Connection details')) . '</h2>
			<p class="pg-card-sub mb-4">' . h(lang(array('string' => 'The site\'s {var:1} keys. Whether labels are made with it, and its other choices, are set on the Shipping card of Site Settings › Ecommerce.', 'vars' => $definition['label']))) . '</p>
			' . $lines . '
			<form method="post" action="connections.php" class="connections-app-form">
				' . get_token_field() . '
				<input type="hidden" name="connections_action" value="label_save">
				<input type="hidden" name="connections_return" value="' . h($id) . '">
				' . $inputs . '
				<div class="d-flex flex-wrap align-items-center gap-3">
					<button type="submit" class="pg-button pg-button-sm pg-button-fill">' . h(lang('Save')) . '</button>' . (pg_label_can($id, 'test') ? '
					<button type="submit" name="submit_try" value="1" class="pg-button pg-button-sm pg-button-quiet"' . ($can_seal ? '' : ' disabled') . '>' . h(lang('Save and try')) . '</button>' : '') . '
				</div>
			</form>
		</section>';

		if (pg_label_keys_stored($fields, $settings)) {
			$page['status_extra'] = '
			<div class="mt-4">
				<button type="button" class="pg-button pg-button-sm pg-button-danger connections-action" data-action="label_remove" data-id="0"
					data-confirm="' . h($settings['enabled']
						? lang(array('string' => 'The {var:1} keys are removed from this site: no labels are made with it until they are entered again.', 'vars' => $definition['label']))
						: lang(array('string' => 'The {var:1} keys are removed from this site.', 'vars' => $definition['label']))) . '">
					<i class="bi bi-x-circle me-1" aria-hidden="true"></i>' . h(lang(array('string' => 'Disconnect {var:1}', 'vars' => $definition['label']))) . '</button>
			</div>';
		}

	}

	$page['uses'] = '
				<a class="pg-card-inner-row connections-row" href="' . h(pg_settings_link('commerce', 'pgset-shipping')) . '">
					<span class="connections-row-main">
						<span class="connections-row-name">' . h(lang('Shipping labels')) . '</span>
						<span class="pg-text-meta d-block">' . h(lang('Site Settings')) . ' › ' . h(lang('Ecommerce')) . ' › ' . h(lang('Shipping')) . '</span>
						<span class="pg-text-meta d-block">' . h($settings['enabled'] ? lang('The Shipping card has it switched on.') : lang('It is switched off on the card, so no labels are made with it.')) . '</span>
					</span>
					<span class="connections-row-side">' . connections_state_pill(pg_label_ready($id) ? 'connected' : 'not_connected') . '</span>
					<i class="bi bi-chevron-right connections-row-chevron" aria-hidden="true"></i>
				</a>';

	return $page;

}

/* UPS's, FedEx's or USPS's page: "Connection details" holds the client ID
   and secret of the application made in the carrier's developer portal (the
   secret never drawn back), with Save and try, for who may open Site
   Settings › Ecommerce; Status has Disconnect while either is stored;
   "Where it is used" leads to the Shipping card, where the real-time rates
   or the address check are switched on and the environment is chosen. */

function connections_carrier_page($page, $id, $may_manage) {

	$definition = pg_carrier_api_definition($id);
	$app = pg_carrier_api_app($id);
	$labels = pg_carrier_api_labels($id);
	$active = pg_carrier_api_switched_on($id);
	$can_keep = pg_connect_schema_ready() && pg_connect_can_seal();

	if ($may_manage && in_array('details', $page['cards'], true)) {

		$lines = '';

		if (!pg_connect_schema_ready()) {
			$lines .= '
				<div class="alert theme-warning small py-3 mb-4">' . h(lang('The database has not been upgraded yet. Run the software update first.')) . '</div>';
		} elseif (!pg_connect_can_seal()) {
			$lines .= '
				<div class="alert theme-warning small py-3 mb-4">' . h(lang('This site has no encryption key, so it cannot keep the client secret of a carrier.')) . '</div>';
		}

		$lines .= '
				<p class="pg-text-meta mb-4">' . lang(array(
					'string' => 'Create an application at {var:1} with these APIs: {var:2}. Then enter its {var:3} and {var:4} here.',
					'vars'   => array(
						'<a href="' . h($definition['portal']) . '" target="_blank" rel="noopener">' . h(preg_replace('#^https://|/$#', '', $definition['portal'])) . '</a>',
						h($definition['products']),
						h($labels['id']),
						h($labels['secret'])))) . '</p>';

		$lines .= pg_carrier_rate_place_html(array($id), 'mb-4') . pg_carrier_origin_notice($id, 'small py-3 mb-4');

		$page['details'] = '
		<section class="pg-card p-5 mb-6" id="connections-details" aria-labelledby="connections-page-details">
			<h2 class="pg-title-section mb-1" id="connections-page-details">' . h(lang('Connection details')) . '</h2>
			<p class="pg-card-sub mb-4">' . h(($id === 'usps')
				? lang('The site\'s USPS application. Its environment, and whether US addresses are verified with it, are set on the Shipping card of Site Settings › Ecommerce.')
				: lang(array('string' => 'The site\'s {var:1} application. Whether its real-time rates are used, its environment and account number are set on the Shipping card of Site Settings › Ecommerce.', 'vars' => $definition['label']))) . '</p>
			' . $lines . '
			<form method="post" action="connections.php" class="connections-app-form">
				' . get_token_field() . '
				<input type="hidden" name="connections_action" value="carrier_save">
				<input type="hidden" name="connections_return" value="' . h($id) . '">
				<div>
					<label class="pg-field-label" for="' . h($id) . '_client_id">' . h($labels['id']) . '</label>
					<input type="text" class="pg-input font-monospace" id="' . h($id) . '_client_id" name="' . h($id) . '_client_id" value="' . h($app['client_id']) . '" maxlength="255" autocomplete="off" spellcheck="false">
				</div>
				<div>
					<label class="pg-field-label" for="' . h($id) . '_client_secret">' . h($labels['secret']) . '</label>
					<input type="password" class="pg-input font-monospace" id="' . h($id) . '_client_secret" name="' . h($id) . '_client_secret" value="" maxlength="255" autocomplete="new-password" spellcheck="false"'
						. ($app['secret_stored'] ? ' placeholder="' . h(lang('Stored. Leave empty to keep it.')) . '"' : '') . '>
				</div>
				<div class="d-flex flex-wrap align-items-center gap-3">
					<button type="submit" class="pg-button pg-button-sm pg-button-fill"' . ($can_keep ? '' : ' disabled') . '>' . h(lang('Save')) . '</button>
					<button type="submit" name="submit_try" value="1" class="pg-button pg-button-sm pg-button-quiet"' . ($can_keep ? '' : ' disabled') . '>' . h(lang('Save and try')) . '</button>
				</div>
			</form>
		</section>';

		if (($app['client_id'] !== '') || $app['secret_stored']) {
			$page['status_extra'] = '
			<div class="mt-4">
				<button type="button" class="pg-button pg-button-sm pg-button-danger connections-action" data-action="carrier_remove" data-id="0"
					data-confirm="' . h($active
						? lang(array('string' => 'The {var:1} keys are removed from this site: real-time information from it stops until they are entered again.', 'vars' => $definition['label']))
						: lang(array('string' => 'The {var:1} keys are removed from this site.', 'vars' => $definition['label']))) . '">
					<i class="bi bi-x-circle me-1" aria-hidden="true"></i>' . h(lang(array('string' => 'Disconnect {var:1}', 'vars' => $definition['label']))) . '</button>
			</div>';
		}

	}

	if ($id === 'usps') {
		$use_name = lang('USPS rates and US address verification');
		$use_line = $active ? lang('US addresses are verified with it at checkout.') : lang('Shipping methods with USPS services get their rates from it.');
	} else {
		$use_name = lang('Live shipping rates at checkout');
		$use_line = $active ? lang('Its real-time rates are switched on.') : lang('Its real-time rates are switched off on the card.');
	}

	$page['uses'] = '
				<a class="pg-card-inner-row connections-row" href="' . h(pg_settings_link('commerce', 'pgset-shipping')) . '">
					<span class="connections-row-main">
						<span class="connections-row-name">' . h($use_name) . '</span>
						<span class="pg-text-meta d-block">' . h(lang('Site Settings')) . ' › ' . h(lang('Ecommerce')) . ' › ' . h(lang('Shipping')) . '</span>
						<span class="pg-text-meta d-block">' . h($use_line) . '</span>
					</span>
					<span class="connections-row-side">' . connections_state_pill(pg_carrier_api_connected($id) ? 'connected' : 'not_connected') . '</span>
					<i class="bi bi-chevron-right connections-row-chevron" aria-hidden="true"></i>
				</a>';

	return $page;

}

/* A CAPTCHA provider's page, Cloudflare Turnstile or hCaptcha: "Connection
   details" holds the site key and secret key the Spam Protection card held
   (the secret never drawn back), for who may open Accounts and sign-in;
   Status has Disconnect while keys are stored; "Where it is used" leads to
   the card, where the provider forms use is chosen. */

function connections_captcha_page($page, $id, $may_manage, $can_seal) {

	$definition = pg_captcha_provider_definition($id);
	$app = pg_captcha_app($id);
	$stored = ($app['site_key'] !== '') || $app['secret_stored'];

	if (($definition !== null) && $may_manage && in_array('details', $page['cards'], true)) {

		$name = 'captcha_' . $id . '_';
		$refusal = pg_captcha_settings_refusal();

		$page['details'] = '
		<section class="pg-card p-5 mb-6" id="connections-details" aria-labelledby="connections-page-details">
			<h2 class="pg-title-section mb-1" id="connections-page-details">' . h(lang('Connection details')) . '</h2>
			<p class="pg-card-sub mb-4">' . lang(array(
				'string' => 'Enter the site key and secret key of a {var:1} widget made for this site\'s domain. Which check forms use is chosen in Site Settings › Accounts and sign-in › Forms and spam.',
				'vars'   => array('<a href="' . h($definition['portal']) . '" target="_blank" rel="noopener">' . h($definition['label']) . '</a>'))) . '</p>
			' . (($refusal === '') ? '' : '<div class="alert theme-warning py-3 small mb-4">' . h($refusal) . '</div>') . '
			<form method="post" action="connections.php" class="connections-app-form">
				' . get_token_field() . '
				<input type="hidden" name="connections_action" value="captcha_save">
				<input type="hidden" name="connections_return" value="' . h($id) . '">
				<div>
					<label class="pg-field-label" for="' . h($name) . 'site_key">' . h(lang('Site Key')) . '</label>
					<input type="text" class="pg-input font-monospace" id="' . h($name) . 'site_key" name="' . h($name) . 'site_key" value="' . h($app['site_key']) . '" maxlength="255" autocomplete="off" spellcheck="false">
				</div>
				<div>
					<label class="pg-field-label" for="' . h($name) . 'secret">' . h(lang('Secret Key')) . '</label>
					<input type="password" class="pg-input font-monospace" id="' . h($name) . 'secret" name="' . h($name) . 'secret" value="" maxlength="255" autocomplete="new-password" spellcheck="false"
						placeholder="' . h(($app['secret_stored'] && ($app['secret'] !== '')) ? lang('Stored. Leave empty to keep it.') : '') . '">
					<div class="pg-field-help">' . h(lang('Kept encrypted with the site\'s key and never shown again. While forms use this provider, changed keys are checked with it before they are saved.')) . '</div>
				</div>
				<div class="d-flex flex-wrap align-items-center gap-3">
					<button type="submit" name="submit_save" value="1" class="pg-button pg-button-sm pg-button-fill"' . ($can_seal ? '' : ' disabled') . '>' . h(lang('Save')) . '</button>
					<button type="submit" name="submit_try" value="1" class="pg-button pg-button-sm pg-button-quiet"' . ($can_seal ? '' : ' disabled') . '>' . h(lang('Save and try')) . '</button>
				</div>
			</form>
		</section>';

		if ($stored) {
			$page['status_extra'] = '
			<div class="mt-4">
				<button type="button" class="pg-button pg-button-sm pg-button-danger connections-action" data-action="captcha_remove" data-id="0"
					data-confirm="' . h(lang(array('string' => 'The {var:1} keys are removed: while forms use it, they show the built-in question until keys are typed again.', 'vars' => ($definition !== null) ? $definition['label'] : $id))) . '">
					<i class="bi bi-x-circle me-1" aria-hidden="true"></i>' . h(lang('Disconnect')) . '</button>
			</div>';
		}

	}

	// Forms ask nothing while the CAPTCHA switch is off, whatever is chosen.
	$in_use = pg_captcha_in_use($id, defined('CAPTCHA') && CAPTCHA, pg_captcha_provider());

	$page['uses'] = '
				<a class="pg-card-inner-row connections-row" href="' . h(pg_settings_link('security', 'pgset-captcha')) . '">
					<span class="connections-row-main">
						<span class="connections-row-name">' . h(lang('A check on forms against bots')) . '</span>
						<span class="pg-text-meta d-block">' . h(lang('Site Settings')) . ' › ' . h(lang('Accounts and sign-in')) . ' › ' . h(lang('Forms and spam')) . '</span>
						<span class="pg-text-meta d-block">' . h($in_use ? lang('Forms use it now.') : lang('Forms do not use it now.')) . '</span>
					</span>
					<span class="connections-row-side">' . connections_state_pill(($app['site_key'] !== '' && $app['secret'] !== '') ? 'connected' : 'not_connected') . '</span>
					<i class="bi bi-chevron-right connections-row-chevron" aria-hidden="true"></i>
				</a>';

	return $page;

}

/* Mailchimp's page: "Connection details" holds the sync switch, the key
   (never drawn back), the list, the store and the sync's limits for who may
   open Site Settings › E-mail › Sending; Status has Disconnect while a key
   is stored; "Where it is used" leads to the Campaign mail row, which shows
   the connection. */

function connections_mailchimp_page($page, $may_manage) {

	require_once(PG_FUNCTIONS_DIR . '/includes/fn/mailchimp_settings.php');

	$app = pg_mailchimp_settings_before();

	if ($may_manage && in_array('details', $page['cards'], true)) {

		$page['details'] = '
		<section class="pg-card p-5 mb-6" id="connections-details" aria-labelledby="connections-page-details">
			<h2 class="pg-title-section mb-1" id="connections-page-details">' . h(lang('Connection details')) . '</h2>
			<p class="pg-card-sub mb-4">' . h(lang('The Mailchimp account, list and store the site\'s customers, orders and products are synced with by the scheduled job.')) . '</p>
			<form method="post" action="connections.php" class="connections-app-form">
				' . get_token_field() . '
				<input type="hidden" name="connections_action" value="mailchimp_save">
				<input type="hidden" name="connections_return" value="mailchimp">
				' . pg_mailchimp_settings_fields($app) . '
			</form>
		</section>';

		if ($app['key_stored']) {
			$page['status_extra'] = '
			<div class="mt-4">
				<button type="button" class="pg-button pg-button-sm pg-button-danger connections-action" data-action="mailchimp_remove" data-id="0"
					data-confirm="' . h(lang('The Mailchimp key is removed and the sync stops: customers, orders and products are no longer sent to Mailchimp.')) . '">
					<i class="bi bi-x-circle me-1" aria-hidden="true"></i>' . h(lang('Disconnect')) . '</button>
			</div>';
		}

	}

	$page['uses'] = '
				<a class="pg-card-inner-row connections-row" href="' . h(pg_settings_link('email', 'pgset-mail-campaign')) . '">
					<span class="connections-row-main">
						<span class="connections-row-name">' . h(lang('Customers, orders and products synced to a list')) . '</span>
						<span class="pg-text-meta d-block">' . h(lang('Site Settings')) . ' › ' . h(lang('E-mail')) . ' › ' . h(lang('Campaign mail')) . '</span>
					</span>
					<span class="connections-row-side">' . connections_state_pill(($app['enabled'] && $app['key_stored']) ? 'connected' : 'not_connected') . '</span>
					<i class="bi bi-chevron-right connections-row-chevron" aria-hidden="true"></i>
				</a>';

	return $page;

}

/* The page of a Communication service, WhatsApp or İYS: "Connection
   details" holds the account the card of Site Settings › Communication held
   (its secrets never drawn back), for who may open that category; Status
   has Disconnect while an account is stored; "Where it is used" leads to the
   cards that use it. */

function connections_contact_page($page, $id, $may_manage) {

	require_once(PG_FUNCTIONS_DIR . '/includes/fn/sms.php');
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/whatsapp.php');
	require_once(PG_FUNCTIONS_DIR . '/includes/iys/settings.php');

	if ($id === 'iys') {

		$app = pg_iys_settings_before();
		$stored = ($app['user'] !== '') || $app['password_stored'];
		$connected = $app['enabled'] && pg_iys_app_complete($app);
		$sub = lang('The İYS account the e-mail and SMS marketing answers are synced with, and how the sync runs.');
		$confirm = lang('The İYS account is removed from this site: marketing answers are no longer synced with İYS.');
		$uses = array(
			array(lang('Marketing consent records'), 'pgset-iys', lang('İYS')),
		);

	} else {

		$app = pg_whatsapp_app();
		$stored = $app['stored'];
		$connected = $app['enabled'] && pg_whatsapp_app_complete($app);
		$sub = lang('The site\'s own WhatsApp Business account on Meta\'s Cloud API, set up in six steps.');
		$confirm = lang('The WhatsApp account is removed from this site: no WhatsApp message goes out and replies no longer arrive.');
		$uses = array(
			array(lang('Template messages and replies into the Workspace'), 'pgset-whatsapp', lang('WhatsApp')),
			array(lang('WhatsApp Messages'), 'pgset-whatsapp-messages', lang('WhatsApp Messages')),
		);

	}

	if ($may_manage && in_array('details', $page['cards'], true)) {

		if ($id === 'iys') {
			$fields = pg_iys_settings_fields();
		} else {
			$test_to = '';

			if (defined('USER_CONTACT_ID') && USER_CONTACT_ID) {
				$digits = pg_sms_contact_number((int) USER_CONTACT_ID);
				$test_to = ($digits !== '') ? '+' . $digits : '';
			}

			$fields = pg_whatsapp_settings_html($app, array(
				'refusal'     => pg_whatsapp_settings_refusal(),
				'webhook_url' => pg_whatsapp_webhook_url(),
				'test_to'     => $test_to,
			));
		}

		$page['details'] = '
		<section class="pg-card p-5 mb-6" id="connections-details" aria-labelledby="connections-page-details">
			<h2 class="pg-title-section mb-1" id="connections-page-details">' . h(lang('Connection details')) . '</h2>
			<p class="pg-card-sub mb-4">' . h($sub) . '</p>
			<form method="post" action="connections.php" class="connections-app-form">
				' . get_token_field() . '
				<input type="hidden" name="connections_action" value="' . h($id) . '_save">
				<input type="hidden" name="connections_return" value="' . h($id) . '">
				' . $fields . '
			</form>
		</section>';

		if ($stored) {
			$page['status_extra'] = '
			<div class="mt-4">
				<button type="button" class="pg-button pg-button-sm pg-button-danger connections-action" data-action="' . h($id) . '_remove" data-id="0"
					data-confirm="' . h($confirm) . '">
					<i class="bi bi-x-circle me-1" aria-hidden="true"></i>' . h(lang('Disconnect')) . '</button>
			</div>';
		}

	}

	foreach ($uses as $use) {
		$page['uses'] .= '
				<a class="pg-card-inner-row connections-row" href="' . h(pg_settings_link('contact', $use[1])) . '">
					<span class="connections-row-main">
						<span class="connections-row-name">' . h($use[0]) . '</span>
						<span class="pg-text-meta d-block">' . h(lang('Site Settings')) . ' › ' . h(lang('Communication')) . ' › ' . h($use[2]) . '</span>
					</span>
					<span class="connections-row-side">' . connections_state_pill($connected ? 'connected' : 'not_connected') . '</span>
					<i class="bi bi-chevron-right connections-row-chevron" aria-hidden="true"></i>
				</a>';
	}

	return $page;

}

/* An SMS provider's page, Netgsm, İleti Merkezi or Twilio: "Connection
   details" holds the provider's account the SMS card of Site Settings ›
   Communication held (its password never drawn back), for who may open that
   category; Status has Disconnect while an account is stored; "Where it is
   used" leads to the SMS card, which keeps the switch and the provider it
   sends through, and to SMS Messages. */

function connections_sms_page($page, $id, $may_manage, $liveform) {

	require_once(PG_FUNCTIONS_DIR . '/includes/fn/sms.php');
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/sms_inbox.php');

	$definition = pg_sms_provider_definition($id);
	$app = pg_sms_app($id);
	$sending = (pg_sms_provider() === $id);

	if ($may_manage && in_array('details', $page['cards'], true)) {

		$page['details'] = '
		<section class="pg-card p-5 mb-6" id="connections-details" aria-labelledby="connections-page-details">
			<h2 class="pg-title-section mb-1" id="connections-page-details">' . h(lang('Connection details')) . '</h2>
			<p class="pg-card-sub mb-4">' . h(lang(array('string' => 'The site\'s {var:1} account. SMS is switched on, and its provider chosen, on the SMS card of Site Settings › Communication.', 'vars' => $definition['label']))) . '</p>
			<form method="post" action="connections.php" class="connections-app-form">
				' . get_token_field() . '
				<input type="hidden" name="connections_action" value="sms_save">
				<input type="hidden" name="connections_return" value="' . h($id) . '">
				' . pg_sms_settings_page_fields($id, $liveform) . '
			</form>
		</section>';

		if (($app['user'] !== '') || $app['password_stored']) {
			$page['status_extra'] = '
			<div class="mt-4">
				<button type="button" class="pg-button pg-button-sm pg-button-danger connections-action" data-action="sms_remove" data-id="0"
					data-confirm="' . h($sending
						? lang(array('string' => 'The {var:1} account is removed from this site: no text message goes out until a provider is connected and chosen again.', 'vars' => $definition['label']))
						: lang(array('string' => 'The {var:1} account is removed from this site.', 'vars' => $definition['label']))) . '">
					<i class="bi bi-x-circle me-1" aria-hidden="true"></i>' . h(lang('Disconnect')) . '</button>
			</div>';
		}

	}

	$uses = array(
		array(lang('SMS messages and codes'), 'pgset-sms', lang('SMS')),
		array(lang('SMS Messages'), 'pgset-sms-messages', lang('SMS Messages')),
	);

	foreach ($uses as $use) {
		$page['uses'] .= '
				<a class="pg-card-inner-row connections-row" href="' . h(pg_settings_link('contact', $use[1])) . '">
					<span class="connections-row-main">
						<span class="connections-row-name">' . h($use[0]) . '</span>
						<span class="pg-text-meta d-block">' . h(lang('Site Settings')) . ' › ' . h(lang('Communication')) . ' › ' . h($use[2]) . '</span>
					</span>
					<span class="connections-row-side">' . connections_state_pill($sending ? 'connected' : 'not_connected') . '</span>
					<i class="bi bi-chevron-right connections-row-chevron" aria-hidden="true"></i>
				</a>';
	}

	return $page;

}

/* Google Analytics' page: "Connection details" holds the Google tag (the
   switch, its ID, the analytics address) and the GA4 property whose figures
   the dashboard shows, for who may open Site Settings › Visitors and
   privacy; Status lists the Google accounts connected for it and has
   Connect; "Where it is used" leads to the tag's card and the dashboard. */

function connections_ga_page($page, $may_manage) {

	require_once(PG_FUNCTIONS_DIR . '/includes/fn/consent.php');
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/google_analytics.php');

	$tag_id = defined('GOOGLE_ANALYTICS_WEB_PROPERTY_ID') ? pg_ga_tag_id(GOOGLE_ANALYTICS_WEB_PROPERTY_ID) : '';
	$tag_on = defined('GOOGLE_ANALYTICS') && GOOGLE_ANALYTICS && ($tag_id !== '');
	$stats_url = defined('STATS_URL') ? (string) STATS_URL : '';
	$ga_state = pg_ga_state();
	$ga_connection = pg_ga_connection($ga_state);
	// The application is asked on this page while it is missing.
	$google_page = in_array('app', $page['cards'], true)
		? '<a href="#connections-app">' . h(lang('Application')) . '</a>'
		: '<a href="' . h(pg_connections_screen_page_url('google')) . '">' . h(lang('Connections')) . ' › Google</a>';

	$consent_on = pg_consent_enabled();
	$cookieless = pg_ga_cookieless();

	$page['status_extra'] = '
			<div class="mt-4">
				<div class="pg-field-label">' . h(lang('Google tag')) . '</div>
				<div class="pg-text-2">' . h($tag_on
					? lang(array('string' => 'On the site\'s pages as {var:1}.', 'vars' => $tag_id))
					: lang('Not on the site\'s pages.')) . '</div>
			</div>' . ($tag_on ? '
			<div class="mt-4">
				<div class="pg-field-label">' . h(lang('Visitors who refuse')) . '</div>
				<div class="pg-text-2">' . h(!$consent_on
					? lang('The cookie notice is off: Google Analytics runs for every visitor.')
					: (pg_ga_cookieless_acts($cookieless, true, $tag_id, true) ? lang('Measured without cookies') : lang('Not measured'))) . '</div>
			</div>' : '') . '
			<div class="mt-4">
				<div class="pg-field-label">' . h(lang('Google Analytics property')) . '</div>
				<div class="pg-text-2">' . h(($ga_state['property'] !== '') ? $ga_state['property_name'] : lang('None chosen')) . '</div>
			</div>';

	if ($may_manage && in_array('details', $page['cards'], true)) {

		// A property chosen through an account disconnected since keeps its
		// block below, so "Stop using this property" stays within reach.
		if (!pg_ga_ready() || (!is_array($ga_connection) && ($ga_state['property'] === ''))) {

			$figures = '<p class="pg-text-2 mb-0">' . ((pg_ga_ready() && pg_connect_app_ready(pg_connect_app('google')))
				? h(lang('Connect a Google account under Status, then choose the property here.'))
				: h(lang('To show Google Analytics figures, set up the Google application first.')) . ' ' . $google_page) . '</p>';

		} elseif ($ga_state['property'] === '') {

			$offered = pg_ga_properties($ga_connection['id']);
			$options = '';

			foreach ($offered['properties'] as $property_id => $property_name) {
				$options .= '<option value="' . h($property_id) . '">' . h($property_name) . '</option>';
			}

			$figures = ($options !== '') ? '
				<div>
					<label class="pg-field-label" for="ga_property">' . h(lang('Google Analytics property')) . '</label>
					<select class="pg-input" id="ga_property" name="ga_property"><option value="">' . h(lang('Choose')) . '</option>' . $options . '</select>
					<div class="pg-field-help">' . h(lang(array('string' => 'Connected as {var:1}.', 'vars' => $ga_connection['label']))) . '</div>
				</div>
				<div class="d-flex flex-wrap align-items-center gap-3">
					<button type="submit" name="submit_save" value="1" class="pg-button pg-button-sm pg-button-fill">' . h(lang('Save')) . '</button>
				</div>' : '
				<div class="alert theme-warning small py-3 mb-0 text-break">' . h(($offered['error'] !== '')
					? lang(array('string' => 'The Google Analytics properties could not be read: {var:1}', 'vars' => $offered['error']))
					: lang('The connected Google account has no Google Analytics 4 property.')) . '</div>';

		} else {

			if (!is_array($ga_connection)) {
				$read = '<div class="alert theme-warning small py-3 mb-0 text-break">' . h(lang('The Google account connected for Google Analytics is no longer there.')) . ' ' . h(lang('Connect a Google account under Status, or stop using this property.')) . '</div>';
			} elseif ($ga_state['fetch_error'] !== '') {
				$read = '<div class="alert theme-warning small py-3 mb-0 text-break">' . h(lang(array('string' => 'The Google Analytics figures could not be read: {var:1}', 'vars' => $ga_state['fetch_error']))) . '</div>';
			} elseif ($ga_state['fetched_at'] > 0) {
				$read = '<p class="pg-text-2 mb-0">' . h(lang(array('string' => 'The figures were read {var:1}; they are read again every few hours.', 'vars' => get_relative_time(array('timestamp' => $ga_state['fetched_at'], 'format' => 'plain_text'))))) . '</p>';
			} else {
				$read = '<p class="pg-text-2 mb-0">' . h(lang('The figures have not been read yet.')) . '</p>';
			}

			$figures = '
				<dl class="pg-kv mb-0"><dt>' . h(lang('Google Analytics property')) . '</dt><dd class="text-break">' . h($ga_state['property_name']) . '</dd></dl>
				' . $read . '
				<div class="d-flex flex-wrap align-items-center gap-3">
					<button type="submit" name="ga_refresh" value="1" class="pg-button pg-button-sm pg-button-quiet"><i class="bi bi-arrow-repeat me-1" aria-hidden="true"></i>' . h(lang('Read the figures now')) . '</button>
					<button type="submit" name="ga_unlink" value="1" class="pg-button pg-button-sm pg-button-danger" onclick="return confirm(' . h(json_encode(lang('Stop showing the figures of this Google Analytics property?'))) . ')"><i class="bi bi-x-circle me-1" aria-hidden="true"></i>' . h(lang('Stop using this property')) . '</button>
				</div>';

		}

		$page['details'] = '
		<section class="pg-card p-5 mb-6" id="connections-details" aria-labelledby="connections-page-details">
			<h2 class="pg-title-section mb-1" id="connections-page-details">' . h(lang('Connection details')) . '</h2>
			<p class="pg-card-sub mb-4">' . h(lang('The Google tag that counts visits on the site\'s pages, and the property whose figures the dashboard shows.')) . '</p>
			<form method="post" action="connections.php" class="connections-app-form">
				' . get_token_field() . '
				<input type="hidden" name="connections_action" value="ga_tag_save">
				<input type="hidden" name="connections_return" value="google_analytics">
				<div class="d-flex align-items-center gap-3">
					<input type="checkbox" class="pg-switch" role="switch" name="google_analytics" value="1" id="google_analytics"' . ((defined('GOOGLE_ANALYTICS') && GOOGLE_ANALYTICS) ? ' checked' : '') . '>
					<label class="pg-text-2" for="google_analytics">' . h(lang('Enable Google Analytics')) . '</label>
				</div>
				<div>
					<label class="pg-field-label" for="google_analytics_web_property_id">' . h(lang('Web Property ID')) . '</label>
					<input type="text" class="pg-input font-monospace" id="google_analytics_web_property_id" name="google_analytics_web_property_id" value="' . h($tag_id) . '" maxlength="50" autocomplete="off" spellcheck="false">
					<div class="pg-field-help">' . h(lang('The Google tag ID of the data stream, for example G-XXXXXXXXXX.')) . '</div>
				</div>
				<div>
					<label class="pg-field-label" for="stats_url">' . h(lang('Website Analytics URL')) . '</label>
					<input type="text" inputmode="url" class="pg-input" id="stats_url" name="stats_url" value="' . h($stats_url) . '" autocomplete="off" spellcheck="false" autocapitalize="off">
					<div class="pg-field-help">' . h(lang('Shown as a link in the Visitors menu. Start it with https://.')) . '</div>
				</div>
				<div>
					<div class="d-flex align-items-center gap-3">
						<input type="checkbox" class="pg-switch" role="switch" name="ga_cookieless" value="1" id="ga_cookieless" aria-describedby="ga_cookieless_help"' . (($cookieless && $consent_on) ? ' checked' : '') . ($consent_on ? '' : ' disabled') . '>
						<label class="pg-text-2" for="ga_cookieless">' . h(lang('Measure visitors who refuse cookies, without cookies')) . '</label>
					</div>
					<div class="pg-field-help" id="ga_cookieless_help">' . ($consent_on
						? h(lang('A visitor who refuses statistics cookies is still measured: Google Analytics loads and sets no cookie, and the visitor\'s IP address, browser and screen size reach Google. Check that your privacy rules allow it; while it is off nothing goes to Google until the visitor accepts.'))
						: h(lang('The cookie notice is off: Google Analytics runs for every visitor.')) . ' <a href="' . h(pg_settings_link('privacy', 'pgset-cookies')) . '">' . h(lang('Site Settings')) . ' › ' . h(lang('Visitors and privacy')) . ' › ' . h(lang('Cookie consent')) . '</a>') . '</div>
				</div>
				<div class="d-flex flex-wrap align-items-center gap-3">
					<button type="submit" name="submit_save" value="1" class="pg-button pg-button-sm pg-button-fill">' . h(lang('Save')) . '</button>
				</div>
			</form>
			<h3 class="pg-field-label mt-6 mb-1">' . h(lang('Google Analytics figures')) . '</h3>
			<p class="pg-field-help mt-0 mb-3">' . h(lang('Shows the visitors, sessions and views Google Analytics counted on the dashboard.')) . '</p>
			<form method="post" action="connections.php" class="connections-app-form">
				' . get_token_field() . '
				<input type="hidden" name="connections_action" value="ga_figures">
				<input type="hidden" name="connections_return" value="google_analytics">
				' . $figures . '
			</form>
		</section>';

	}

	$page['uses'] = '
				<a class="pg-card-inner-row connections-row" href="' . h(pg_settings_link('privacy', 'pgset-analytics')) . '">
					<span class="connections-row-main">
						<span class="connections-row-name">' . h(lang('The Google tag on the site\'s pages')) . '</span>
						<span class="pg-text-meta d-block">' . h(lang('Site Settings')) . ' › ' . h(lang('Visitors and privacy')) . ' › ' . h(lang('Visitor Tracking')) . '</span>
					</span>
					<span class="connections-row-side">' . connections_state_pill($tag_on ? 'connected' : 'not_connected') . '</span>
					<i class="bi bi-chevron-right connections-row-chevron" aria-hidden="true"></i>
				</a>
				<a class="pg-card-inner-row connections-row" href="' . h(OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/') . '">
					<span class="connections-row-main">
						<span class="connections-row-name">' . h(lang('Google Analytics figures')) . '</span>
						<span class="pg-text-meta d-block">' . h(lang('Dashboard')) . '</span>
					</span>
					<span class="connections-row-side">' . connections_state_pill(pg_ga_linked($ga_state) ? 'connected' : 'not_connected') . '</span>
					<i class="bi bi-chevron-right connections-row-chevron" aria-hidden="true"></i>
				</a>';

	return $page;

}

/* An address autocomplete provider's page, Google Places, Mapbox or Photon:
   "Connection details" holds the key (never drawn back) or Photon's server
   the Address Autocomplete card of Site Settings › Ecommerce held, with
   Save and try on a test address, for who may open that category; Status
   has Disconnect while an account is stored; "Where it is used" leads to the
   card, which keeps the switch and the provider. */

function connections_addr_page($page, $id, $may_manage) {

	$definition = pg_addr_provider_definition($id);
	$app = pg_addr_app($id);
	$on = (pg_addr_provider() === $id);

	if ($may_manage && in_array('details', $page['cards'], true)) {

		$refusal = pg_addr_settings_refusal();

		$page['details'] = '
		<section class="pg-card p-5 mb-6" id="connections-details" aria-labelledby="connections-page-details">
			<h2 class="pg-title-section mb-1" id="connections-page-details">' . h(lang('Connection details')) . '</h2>
			<p class="pg-card-sub mb-4">' . h(lang(array('string' => 'The site\'s {var:1} connection. Address autocomplete is switched on, and its provider chosen, on the Address Autocomplete card of Site Settings › Ecommerce.', 'vars' => $definition['label']))) . '</p>
			' . (($refusal !== '') ? '<div class="alert theme-warning small py-3 mb-4">' . h($refusal) . '</div>' : '') . '
			<form method="post" action="connections.php" class="connections-app-form">
				' . get_token_field() . '
				<input type="hidden" name="connections_action" value="addr_save">
				<input type="hidden" name="connections_return" value="' . h($id) . '">
				' . pg_addr_page_fields($id, $refusal === '') . '
			</form>
		</section>';

		if ($app['exists']) {
			$page['status_extra'] = '
			<div class="mt-4">
				<button type="button" class="pg-button pg-button-sm pg-button-danger connections-action" data-action="addr_remove" data-id="0"
					data-confirm="' . h($on
						? lang(array('string' => 'The {var:1} connection is removed from this site: the address forms give no suggestions until a provider is connected and switched on again.', 'vars' => $definition['label']))
						: lang(array('string' => 'The {var:1} connection is removed from this site.', 'vars' => $definition['label']))) . '">
					<i class="bi bi-x-circle me-1" aria-hidden="true"></i>' . h(lang('Disconnect')) . '</button>
			</div>';
		}

	}

	$page['uses'] = '
				<a class="pg-card-inner-row connections-row" href="' . h(pg_settings_link('commerce', 'pgset-address-autocomplete')) . '">
					<span class="connections-row-main">
						<span class="connections-row-name">' . h(lang('Address suggestions in the address forms')) . '</span>
						<span class="pg-text-meta d-block">' . h(lang('Site Settings')) . ' › ' . h(lang('Ecommerce')) . ' › ' . h(lang('Address Autocomplete')) . '</span>
						<span class="pg-text-meta d-block">' . h($on ? lang('The forms ask it for suggestions.') : lang('It is not the provider switched on on the card.')) . '</span>
					</span>
					<span class="connections-row-side">' . connections_state_pill($on ? 'connected' : 'not_connected') . '</span>
					<i class="bi bi-chevron-right connections-row-chevron" aria-hidden="true"></i>
				</a>';

	return $page;

}

/* Google reviews' page: "Connection details" takes the Places API key
   (sealed, never drawn back) and the Place ID for who may open Site
   Settings › Integrations, Status has Disconnect, and "Where it is used"
   leads to the Google Reviews card, the widget's home, and the feedback
   survey's review invitation, which reads the Place ID. */

function connections_grev_page($page, $may_manage, $can_seal) {

	$state = pg_grev_state();
	$connected = pg_grev_configured();

	if ($may_manage && in_array('details', $page['cards'], true)) {

		$page['details'] = '
		<section class="pg-card p-5 mb-6" id="connections-details" aria-labelledby="connections-page-details">
			<h2 class="pg-title-section mb-1" id="connections-page-details">' . h(lang('Connection details')) . '</h2>
			<p class="pg-card-sub mb-4">' . h(lang('The key and the place the Google Reviews widget reads the rating and reviews of.')) . '</p>
			' . ($can_seal ? '' : '<div class="alert theme-warning small py-3 mb-4">' . h(lang('Google reviews need the site\'s encryption key to keep the API key.')) . '</div>') . '
			<form method="post" action="connections.php" class="connections-app-form">
				' . get_token_field() . '
				<input type="hidden" name="connections_action" value="grev_save">
				<input type="hidden" name="connections_return" value="google_reviews">
				<div>
					<label class="pg-field-label" for="google_reviews_key">' . h(lang('Places API Key')) . '</label>
					<input type="password" class="pg-input font-monospace" id="google_reviews_key" name="google_reviews_key" value="" maxlength="200" autocomplete="new-password" spellcheck="false"
						placeholder="' . h(($state['key'] !== '') ? lang('Stored. Leave empty to keep it.') : '') . '">
					<div class="pg-field-help">' . h(lang('The key of a Google Cloud project with billing and the Places API (New) on. Restrict the key to this server. It is stored encrypted and never shown again.')) . '</div>
				</div>
				<div>
					<label class="pg-field-label" for="google_reviews_place_id">' . h(lang('Place ID')) . '</label>
					<input type="text" class="pg-input font-monospace" id="google_reviews_place_id" name="google_reviews_place_id" value="' . h($state['place_id']) . '" maxlength="300" autocomplete="off" spellcheck="false">
					<div class="pg-field-help">' . lang(array(
						'string' => 'Find your business with Google\'s {var:1} and copy its Place ID.',
						'vars'   => array('<a href="https://developers.google.com/maps/documentation/places/web-service/place-id" target="_blank" rel="noopener">' . h(lang('Place ID Finder')) . '</a>'))) . '</div>
				</div>
				<div class="d-flex flex-wrap align-items-center gap-3">
					<button type="submit" name="submit_save" value="1" class="pg-button pg-button-sm pg-button-fill"' . ($can_seal ? '' : ' disabled') . '>' . h(lang('Save')) . '</button>
					<button type="submit" name="submit_try" value="1" class="pg-button pg-button-sm pg-button-quiet"' . ($can_seal ? '' : ' disabled') . '>' . h(lang('Save and try')) . '</button>
				</div>
			</form>
		</section>';

		if (($state['key'] !== '') || ($state['place_id'] !== '')) {
			$page['status_extra'] = '
			<div class="mt-4">
				<button type="button" class="pg-button pg-button-sm pg-button-danger connections-action" data-action="grev_remove" data-id="0"
					data-confirm="' . h(lang('The Places API key and the Place ID are removed: the Google Reviews widget shows nothing and the review invitation is not shown until they are typed again.')) . '">
					<i class="bi bi-x-circle me-1" aria-hidden="true"></i>' . h(lang('Disconnect')) . '</button>
			</div>';
		}

	}

	$page['uses'] = '
				<a class="pg-card-inner-row connections-row" href="' . h(pg_settings_link('api', 'pgset-google-reviews')) . '">
					<span class="connections-row-main">
						<span class="connections-row-name">' . h(lang('The Google Reviews widget')) . '</span>
						<span class="pg-text-meta d-block">' . h(lang('Site Settings')) . ' › ' . h(lang('Integrations')) . ' › ' . h(lang('Google reviews')) . '</span>
					</span>
					<span class="connections-row-side">' . connections_state_pill($connected ? 'connected' : 'not_connected') . '</span>
					<i class="bi bi-chevron-right connections-row-chevron" aria-hidden="true"></i>
				</a>
				<a class="pg-card-inner-row connections-row" href="' . h(OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/messages_surveys.php') . '">
					<span class="connections-row-main">
						<span class="connections-row-name">' . h(lang('The review invitation after a survey answer')) . '</span>
						<span class="pg-text-meta d-block">' . h(lang('Messages')) . ' › ' . h(lang('Surveys')) . '</span>
					</span>
					<span class="connections-row-side">' . connections_state_pill(($state['place_id'] !== '') ? 'connected' : 'not_connected') . '</span>
					<i class="bi bi-chevron-right connections-row-chevron" aria-hidden="true"></i>
				</a>';

	return $page;

}

/* Claude's page: "Connection details" holds the routine's address and
   token, typed as step 4 of "Set up on claude.ai" says, for the Workspace's
   administrator who may open Site Settings › Assistants and agents. "Where
   it is used" leads to Claude's row there, where the switch, the
   application, the key and Try stay. */

function connections_claude_page($page, $may_manage) {

	$config = function_exists('ws_claude_config') ? ws_claude_config(true) : array('routine_url' => '', 'token_set' => false);

	if ($may_manage && in_array('details', $page['cards'], true)) {
		require_once(PG_FUNCTIONS_DIR . '/includes/workspace/claude.php');
		require_once(PG_FUNCTIONS_DIR . '/includes/workspace/claude_setup.php');
		$page['details'] = ws_claude_connection_card_html(array(
			'routine_url' => (string) $config['routine_url'],
			'token_set'   => !empty($config['token_set']),
			'token_field' => get_token_field(),
			'can_seal'    => pg_connect_can_seal(),
			'https'       => (URL_SCHEME === 'https://'),
		)) . ws_claude_fold_script();
	}

	$ready = function_exists('ws_claude_ready') && ws_claude_ready();

	$page['uses'] = '
				<a class="pg-card-inner-row connections-row" href="' . h(pg_settings_link('workspace_assistants', 'pgset-ws-claude')) . '">
					<span class="connections-row-main">
						<span class="connections-row-name">' . h(lang('Claude in the channels, through a routine')) . '</span>
						<span class="pg-text-meta d-block">' . h(lang('Site Settings')) . ' › ' . h(lang('Assistants and agents')) . ' › Claude</span>
					</span>
					<span class="connections-row-side">' . connections_state_pill($ready ? 'connected' : 'not_connected') . '</span>
					<i class="bi bi-chevron-right connections-row-chevron" aria-hidden="true"></i>
				</a>';

	return $page;

}

/* A ready-made MCP connector's page: "Connection details" holds the server
   added from it, its address and sign-in, for the Workspace's administrator
   who may open Site Settings › Assistants and agents. "Where it is used"
   leads to the MCP servers row there, where its tools are turned on. */

function connections_mcp_page($page, $page_id, $may_manage, $kept) {

	$key = pg_connections_screen_mcp_connector($page_id);
	$server = null;

	if (function_exists('ws_mcp_ready') && ws_mcp_ready()) {
		require_once(PG_FUNCTIONS_DIR . '/includes/workspace/mcp_catalogue.php');
		$added = ws_mcp_catalogue_added(ws_mcp_servers());
		$server = isset($added[$key]) ? $added[$key] : null;
	}

	if ($may_manage && in_array('details', $page['cards'], true)) {
		require_once(PG_FUNCTIONS_DIR . '/includes/workspace/mcp.php');
		require_once(PG_FUNCTIONS_DIR . '/includes/workspace/mcp_catalogue.php');
		$page['details'] = ws_mcp_connection_card_html($key, $server, is_array($kept) ? $kept : ws_mcp_settings_kept(null), pg_connections_screen_page_url($page_id));
	}

	if ($server) {
		require_once(PG_FUNCTIONS_DIR . '/includes/workspace/mcp.php');
	}

	$state = $server ? ws_mcp_settings_state_badge(ws_mcp_server_state($server)['state']) : null;

	$page['uses'] = '
				<a class="pg-card-inner-row connections-row" href="' . h(pg_settings_link('workspace_assistants', 'pgset-ws-mcp')) . '">
					<span class="connections-row-main">
						<span class="connections-row-name">' . h(lang('Tools for the Workspace\'s assistants')) . '</span>
						<span class="pg-text-meta d-block">' . h(lang('Site Settings')) . ' › ' . h(lang('Assistants and agents')) . ' › ' . h(lang('MCP servers')) . '</span>
					</span>
					<span class="connections-row-side">' . ($state ? '<span class="pg-pill ' . h($state[0]) . '">' . h($state[1]) . '</span>' : connections_state_pill('not_connected')) . '</span>
					<i class="bi bi-chevron-right connections-row-chevron" aria-hidden="true"></i>
				</a>';

	return $page;

}

/* Slack's, Microsoft Teams' and Telegram's pages: "Connection details"
   lists that service's targets, each with its name, alert codes, Workspace
   events, Save, "Save and send a test" and Delete, then Add a target, for
   who may open Site Settings › Updates and maintenance. "Where it is used"
   leads to the Alerts card and the Chat notifications card. */

function connections_notify_page($page, $kind, $may_manage) {

	require_once(PG_FUNCTIONS_DIR . '/includes/fn/notify_channels_page.php');

	$ready = pg_connect_schema_ready() && pg_connect_can_seal();
	$targets = $ready ? pg_notify_targets(true) : array();
	$count = pg_notify_target_counts($targets)[$kind];

	if ($may_manage && in_array('details', $page['cards'], true)) {
		$page['details'] = pg_notify_page_details($kind, $targets, pg_notify_alert_groups(pg_ops_alert_codes()), pg_notify_events(), $ready,
			function_exists('pg_cron_job_is_enabled') && pg_cron_job_is_enabled('api_webhook_job'));
	}

	$uses = array(
		array(lang('Operations alerts'), 'pgset-alerts', lang('Alerts')),
		array(lang('Chat notifications'), 'pgset-chat-notify', lang('Chat notifications')),
	);

	foreach ($uses as $use) {
		$page['uses'] .= '
				<a class="pg-card-inner-row connections-row" href="' . h(pg_settings_link('maintenance', $use[1])) . '">
					<span class="connections-row-main">
						<span class="connections-row-name">' . h($use[0]) . '</span>
						<span class="pg-text-meta d-block">' . h(lang('Site Settings')) . ' › ' . h(lang('Updates and maintenance')) . ' › ' . h($use[2]) . '</span>
					</span>
					<span class="connections-row-side">' . connections_state_pill(($count > 0) ? 'connected' : 'not_connected') . '</span>
					<i class="bi bi-chevron-right connections-row-chevron" aria-hidden="true"></i>
				</a>';
	}

	return $page;

}

/* Google Merchant Center's page: "Connection details" holds what the
   Product Feeds card held, the Merchant Center account, its country, the
   feed registered as a data source and the product issues, for who may
   open Site Settings › Ecommerce; Status lists the Google accounts
   connected for it and has Connect; "Where it is used" leads to the feed's
   card and the Marketplaces screen, where each product's push runs. */

function connections_merchant_page($page, $may_manage) {

	$state = pg_merchant_state();
	$connection = pg_merchant_connection($state);
	$account_name = $state['account_name'] . (($state['account_name'] !== $state['account']) ? ' (' . $state['account'] . ')' : '');

	$page['status_extra'] = '
			<div class="mt-4">
				<div class="pg-field-label">' . h(lang('Merchant Center account')) . '</div>
				<div class="pg-text-2 text-break">' . h(($state['account'] !== '') ? $account_name : lang('None chosen')) . '</div>
			</div>';

	if ($may_manage && in_array('details', $page['cards'], true)) {

		$country = ($state['country'] !== '')
			? $state['country']
			: pg_merchant_default_country(defined('ORGANIZATION_COUNTRY') ? ORGANIZATION_COUNTRY : '', defined('BASE_CURRENCY_CODE') ? BASE_CURRENCY_CODE : '');

		$country_field = '
				<div>
					<label for="merchant_center_country" class="pg-field-label">' . h(lang('Country')) . '</label>
					<input type="text" name="merchant_center_country" id="merchant_center_country" class="pg-input text-uppercase" maxlength="2" pattern="[A-Za-z]{2}" value="' . h($country) . '" placeholder="TR" autocomplete="off">
					<div class="pg-field-help">' . h(lang('Two letters, the country the products are sold in.')) . '</div>
				</div>';

		if (!pg_merchant_ready()) {

			$body = '<div class="alert theme-warning small py-3 mb-0">' . h(lang('The database has not been upgraded yet. Run the software update first.')) . '</div>';

		} elseif (!is_array($connection)) {

			$body = '<p class="pg-text-2 mb-0">' . (pg_connect_app_ready(pg_connect_app('google'))
				? h(lang('Connect a Google account under Status, then choose the Merchant Center account here.'))
				: h(lang('To connect Merchant Center, set up the Google application first.')) . ' ' . (in_array('app', $page['cards'], true)
					? '<a href="#connections-app">' . h(lang('Application')) . '</a>'
					: '<a href="' . h(pg_connections_screen_page_url('google')) . '">' . h(lang('Connections')) . ' › Google</a>')) . '</p>';

		} elseif ($state['account'] === '') {

			$offered = connections_drawn(function () use ($connection) {
				return pg_merchant_accounts($connection['id']);
			});
			$options = '';

			foreach ($offered['accounts'] as $merchant_id => $merchant_name) {
				$options .= '<option value="' . h($merchant_id) . '">' . h($merchant_name . (($merchant_name !== (string) $merchant_id) ? ' (' . $merchant_id . ')' : '')) . '</option>';
			}

			$body = ($options !== '') ? '
				<div>
					<label class="pg-field-label" for="merchant_account">' . h(lang('Merchant Center account')) . '</label>
					<select class="pg-input" id="merchant_account" name="merchant_account"><option value="">' . h(lang('Choose')) . '</option>' . $options . '</select>
					<div class="pg-field-help">' . h(lang(array('string' => 'Connected as {var:1}.', 'vars' => $connection['label']))) . '</div>
				</div>' . $country_field . '
				<p class="pg-field-help my-0">' . h(lang('When you save, Google is given the address of the Google Merchant Center feed and fetches it every day.')) . '</p>
				<div class="d-flex flex-wrap align-items-center gap-3">
					<button type="submit" class="pg-button pg-button-sm pg-button-fill">' . h(lang('Save')) . '</button>
				</div>' : '
				<div class="alert theme-warning small py-3 mb-0 text-break">' . h(($offered['error'] !== '')
					? lang(array('string' => 'The Merchant Center accounts could not be read: {var:1}', 'vars' => $offered['error']))
					: lang('The connected Google account has no Merchant Center account.')) . '</div>';

		} else {

			// The data source line: registered, failed, or not yet.
			if ($state['register_error'] !== '') {
				$source = '<div class="alert theme-warning small py-3 mb-0 text-break">' . h(lang(array('string' => 'The feed could not be registered in Merchant Center: {var:1}', 'vars' => $state['register_error']))) . '</div>';
			} elseif ($state['data_source'] !== '') {
				$source = '<p class="pg-text-2 mb-0">' . h(lang(array('string' => 'Merchant Center fetches the feed every day (registered {var:1}).', 'vars' => get_relative_time(array('timestamp' => $state['registered_at'], 'format' => 'plain_text'))))) . '</p>';
			} else {
				$source = '<p class="pg-text-2 mb-0">' . h(lang('The feed is not registered in Merchant Center yet.')) . '</p>';
			}

			// The issues line: the last reading, or why there is none.
			$counts = $state['issues']['counts'];

			if ($state['check_error'] !== '') {
				$issues = '<div class="alert theme-warning small py-3 mb-0 text-break">' . h(lang(array('string' => 'The product issues could not be read: {var:1}', 'vars' => $state['check_error']))) . '</div>';
			} elseif ($state['checked_at'] > 0) {
				$list = '';

				foreach ($state['issues']['top'] as $issue) {
					$text = h($issue['description']) . ' · ' . h(lang(array('string' => '{var:1} product(s)', 'vars' => (int) $issue['products'])));

					$list .= '<li>' . (($issue['help'] !== '')
						? '<a href="' . h($issue['help']) . '" target="_blank" rel="noopener noreferrer">' . $text . '</a>'
						: $text) . '</li>';
				}

				$issues = '<p class="pg-text-2 mb-0">' . h(lang(array('string' => 'Issues: {var:1} disapproving, {var:2} demoting, {var:3} warnings (read {var:4}).', 'vars' => array(
					(int) $counts['DISAPPROVED'],
					(int) $counts['DEMOTED'],
					(int) $counts['NOT_IMPACTED'],
					get_relative_time(array('timestamp' => $state['checked_at'], 'format' => 'plain_text')),
				)))) . '</p>' . (($list !== '') ? '<ul class="pg-text-2 mb-0">' . $list . '</ul>' : '');
			} else {
				$issues = '<p class="pg-text-2 mb-0">' . h(lang('The product issues have not been read yet.')) . '</p>';
			}

			$body = '
				<dl class="pg-kv mb-0"><dt>' . h(lang('Merchant Center account')) . '</dt><dd class="text-break"><a href="' . h(pg_merchant_center_url($state['account'])) . '" target="_blank" rel="noopener noreferrer">' . h($account_name) . '</a></dd></dl>
				' . $source . '
				' . $issues . '
				' . $country_field . '
				<div class="d-flex flex-wrap align-items-center gap-3">
					<button type="submit" class="pg-button pg-button-sm pg-button-fill">' . h(lang('Save')) . '</button>
					<button type="submit" name="merchant_register" value="1" class="pg-button pg-button-sm pg-button-quiet"><i class="bi bi-cloud-upload me-1" aria-hidden="true"></i>' . h(lang('Register the feed again')) . '</button>
					<button type="submit" name="merchant_check" value="1" class="pg-button pg-button-sm pg-button-quiet"><i class="bi bi-clipboard-check me-1" aria-hidden="true"></i>' . h(lang('Check issues now')) . '</button>
					<button type="submit" name="merchant_unlink" value="1" class="pg-button pg-button-sm pg-button-danger" onclick="return confirm(' . h(json_encode(lang('Stop using this Merchant Center account? The data source stays in Merchant Center until you delete it there.'))) . ')"><i class="bi bi-x-circle me-1" aria-hidden="true"></i>' . h(lang('Stop using this account')) . '</button>
				</div>';

		}

		$page['details'] = '
		<section class="pg-card p-5 mb-6" id="connections-details" aria-labelledby="connections-page-details">
			<h2 class="pg-title-section mb-1" id="connections-page-details">' . h(lang('Connection details')) . '</h2>
			<p class="pg-card-sub mb-4">' . h(lang('Gives Google the address of the product feed to fetch every day and shows the product problems Merchant Center reports.')) . '</p>
			<form method="post" action="connections.php" class="connections-app-form">
				' . get_token_field() . '
				<input type="hidden" name="connections_action" value="merchant_save">
				<input type="hidden" name="connections_return" value="merchant_center">
				' . $body . '
			</form>
		</section>';

	}

	$registered = ($state['data_source'] !== '') && ($state['register_error'] === '');

	$page['uses'] = '
				<a class="pg-card-inner-row connections-row" href="' . h(pg_settings_link('commerce', 'pgset-feeds')) . '">
					<span class="connections-row-main">
						<span class="connections-row-name">' . h(lang('The Google Merchant Center feed')) . '</span>
						<span class="pg-text-meta d-block">' . h(lang('Site Settings')) . ' › ' . h(lang('Ecommerce')) . ' › ' . h(lang('Product Feeds')) . '</span>
					</span>
					<span class="connections-row-side">' . connections_state_pill($registered ? 'connected' : 'not_connected') . '</span>
					<i class="bi bi-chevron-right connections-row-chevron" aria-hidden="true"></i>
				</a>
				<a class="pg-card-inner-row connections-row" href="' . h(OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/marketplace_settings.php') . '">
					<span class="connections-row-main">
						<span class="connections-row-name">' . h(lang('Each product\'s price and stock')) . '</span>
						<span class="pg-text-meta d-block">' . h(lang('System tools')) . ' › ' . h(lang('Marketplaces')) . '</span>
					</span>
					<span class="connections-row-side">' . connections_state_pill(($state['account'] !== '') ? 'connected' : 'not_connected') . '</span>
					<i class="bi bi-chevron-right connections-row-chevron" aria-hidden="true"></i>
				</a>';

	return $page;

}

/* A driver's own credential boxes (Logo İşbaşı) on its page: a select for
   a choice, a password box drawn empty with "Stored" and a "remove" tick
   when one is kept (a stored secret never goes back to the browser), a
   text box with its value; then Save and Save and try. */

function connections_edoc_fields($id) {

	$stored = erp_edoc_credentials($id);
	$html = '';

	foreach (erp_edoc_fields($id) as $field) {

		$name = 'edoc_' . $id . '_' . $field['name'];
		$value = (string) ($stored[$field['name']] ?? '');

		// A required box says so to screen readers only: the server refuses
		// what is missing and marks it, so no required attribute stops the
		// whole form.
		$aria = !empty($field['required']) ? ' aria-required="true"' : '';

		if (($field['type'] === 'select') && !empty($field['options'])) {
			$control = '<select class="pg-input" id="' . h($name) . '" name="' . h($name) . '"' . $aria . '>';

			foreach ((array) $field['options'] as $option => $option_label) {
				$control .= '<option value="' . h((string) $option) . '"' . (((string) $option === $value) ? ' selected' : '') . '>' . h((string) $option_label) . '</option>';
			}

			$control .= '</select>';
		} elseif ($field['type'] === 'password') {
			$control = '<input type="password" class="pg-input font-monospace" id="' . h($name) . '" name="' . h($name) . '" value="" autocomplete="new-password" spellcheck="false"' . $aria . (($value !== '') ? ' placeholder="' . h(lang('Stored. Leave empty to keep it.')) . '"' : '') . '>';

			if ($value !== '') {
				$control .= '
					<div class="form-field mb-0 mt-2">
						<input value="1" class="check" type="checkbox" id="' . h($name) . '_clear" name="' . h($name) . '_clear">
						<label class="fg-danger" for="' . h($name) . '_clear">' . h(lang('Remove the saved value')) . '</label>
					</div>';
			}
		} else {
			$control = '<input type="text" class="pg-input" id="' . h($name) . '" name="' . h($name) . '" value="' . h($value) . '" autocomplete="off" spellcheck="false"' . $aria . '>';
		}

		$html .= '
				<div>
					<label class="pg-field-label" for="' . h($name) . '">' . h($field['label']) . (!empty($field['required']) ? '<span class="pg-required-marker fg-danger ms-1" aria-hidden="true">*</span>' : '') . '</label>
					' . $control . (($field['help'] !== '') ? '
					<div class="pg-field-help">' . h($field['help']) . '</div>' : '') . '
				</div>';

	}

	return $html . '
				<div class="d-flex flex-wrap align-items-center gap-3">
					<button type="submit" class="pg-button pg-button-sm pg-button-fill">' . h(lang('Save')) . '</button>
					<button type="submit" name="submit_try" value="1" class="pg-button pg-button-sm pg-button-quiet">' . h(lang('Save and try')) . '</button>
				</div>';

}

/* An e-document provider's page, Paraşüt or Logo İşbaşı: "Connection
   details" holds what the E-Invoice card of Site Settings › Accounting
   held, for who may open that category: Paraşüt's application, connect
   steps and grant, or the driver's own boxes with Save and try; Status
   says what is kept, the last check and the environment, with
   Disconnect; "Where it is used" leads to the card, which picks the
   provider, and for Paraşüt to the order screen's own buttons. */

function connections_edoc_page($page, $id, $may_manage, $draft = null, $can_seal = false, $redirect_uri = '') {

	require_once(PG_FUNCTIONS_DIR . '/includes/erp/bootstrap.php');

	$info = erp_edoc_info($id);

	if ($info === null) {
		return $page;
	}

	$own = ($id === 'parasut');
	$active = (erp_edoc_active() === $id);
	// Something to disconnect: a token or a secret kept, or any stored box.
	$kept = $own ? (erp_edoc_connected($id) || (implode('', _parasut_credentials()) !== '') || is_array(parasut_devhub_connection())) : (array_filter(array_map('strval', erp_edoc_credentials($id)), 'strlen') !== array());
	$row = erp_edoc_provider_row($id);
	$environment = erp_edoc_environment($id);

	if ($own) {
		$line = parasut_connection_line(parasut_connection_status())['text'];
	} elseif (erp_edoc_connected($id)) {
		$line = lang('The credentials are stored.');
	} else {
		$line = $kept ? lang('Some required credentials are missing.') : lang('No credentials are stored.');
	}

	$page['status_extra'] = '
			<div class="mt-4">
				<div class="pg-field-label">' . h(lang('Connection')) . '</div>
				<div class="pg-text-2 text-break">' . (($own && !empty($environment['is_test'])) ? '<span class="pg-pill pg-tone-amber">' . h((string) $environment['label']) . '</span> ' : '') . h($line) . ((!$own && !empty($environment['is_test'])) ? ' <span class="pg-pill pg-tone-amber">' . h((string) $environment['label']) . '</span>' : '') . '</div>
				' . ((is_array($row) && ((int) $row['checked_at'] > 0))
					? '<div class="pg-text-meta mt-1">' . h(lang(array('string' => 'Last checked {var:1}: {var:2}', 'vars' => array(get_absolute_time(array('timestamp' => (int) $row['checked_at'], 'format' => 'plain_text')), (string) $row['check_message'])))) . '</div>'
					: '') . '
			</div>';

	if ($may_manage && in_array('details', $page['cards'], true)) {

		$page['details'] = '
		<section class="pg-card p-5 mb-6" id="connections-details" aria-labelledby="connections-page-details">
			<h2 class="pg-title-section mb-1" id="connections-page-details">' . h(lang('Connection details')) . '</h2>
			<p class="pg-card-sub mb-4">' . h(lang(array('string' => 'The site\'s {var:1} connection. Which provider carries the documents is picked on the E-Invoice card of Site Settings › Accounting.', 'vars' => $info['label']))) . ' ' . h($info['settings_note']) . '</p>
			' . ($own ? connections_parasut_devhub_part($draft, $can_seal, $redirect_uri) : '') . '
			<form method="post" action="connections.php" class="connections-app-form d-flex flex-column gap-5' . ($own ? ' mt-6' : '') . '">
				' . get_token_field() . '
				<input type="hidden" name="connections_action" value="' . ($own ? 'parasut_save' : 'edoc_save') . '">
				<input type="hidden" name="connections_return" value="' . h($id) . '">
				' . ($own ? parasut_page_fields_html() : connections_edoc_fields($id)) . '
			</form>
		</section>';

		if ($kept) {
			$page['status_extra'] .= '
			<div class="mt-4">
				<button type="button" class="pg-button pg-button-sm pg-button-danger connections-action" data-action="' . ($own ? 'parasut_remove' : 'edoc_remove') . '" data-id="0"
					data-confirm="' . h($active
						? lang(array('string' => 'The {var:1} connection is removed from this site: no e-document can be sent until it is connected again.', 'vars' => $info['label']))
						: lang(array('string' => 'The {var:1} connection is removed from this site.', 'vars' => $info['label']))) . '">
					<i class="bi bi-x-circle me-1" aria-hidden="true"></i>' . h(lang('Disconnect')) . '</button>
			</div>';
		}

	}

	$card = h(lang('Site Settings')) . ' › ' . h(lang('Accounting')) . ' › ' . h(lang('E-Invoice'));

	$page['uses'] = '
				<a class="pg-card-inner-row connections-row" href="' . h(pg_settings_link('accounting', 'pgset-invoice')) . '">
					<span class="connections-row-main">
						<span class="connections-row-name">' . h(lang('The ERP\'s e-documents')) . '</span>
						<span class="pg-text-meta d-block">' . $card . '</span>
						<span class="pg-text-meta d-block">' . h($active ? lang('It is the e-document provider picked on the card.') : lang('It is not the provider picked on the card.')) . '</span>
					</span>
					<span class="connections-row-side">' . connections_state_pill($active ? 'connected' : 'not_connected') . '</span>
					<i class="bi bi-chevron-right connections-row-chevron" aria-hidden="true"></i>
				</a>';

	if ($own) {
		$legacy = defined('ENABLE_PARASUT') && ((int) ENABLE_PARASUT === 1);

		$page['uses'] .= '
				<a class="pg-card-inner-row connections-row" href="' . h(pg_settings_link('accounting', 'pgset-invoice')) . '">
					<span class="connections-row-main">
						<span class="connections-row-name">' . h(lang('The order screen\'s Create Invoice and E-Shipment')) . '</span>
						<span class="pg-text-meta d-block">' . $card . ' › ' . h(lang('Use Paraşüt')) . '</span>
					</span>
					<span class="connections-row-side">' . connections_state_pill($legacy ? 'connected' : 'not_connected') . '</span>
					<i class="bi bi-chevron-right connections-row-chevron" aria-hidden="true"></i>
				</a>';
	}

	return $page;

}

/* Paraşüt's client from the Developer Portal, first in its "Connection
   details": the application boxes as every provider's page draws them
   (Client ID, Client secret, the read-only Redirect address with Copy),
   then Connect, which sends the browser to Paraşüt and brings it back to
   this page (connect.php). The older way's form follows it. */

function connections_parasut_devhub_part($draft, $can_seal, $redirect_uri) {

	$provider = pg_connect_provider('parasut');

	if (!is_array($provider)) {
		return '';
	}

	$app = pg_connect_app('parasut');
	$ready = pg_connect_app_ready($app);
	$hint = connections_app_hint($app);
	$connection = parasut_devhub_connection();

	$connect = $ready
		? '
			<form method="post" action="connect.php" class="mt-4">
				' . pg_connect_start_fields('parasut', 'parasut', 'connections.php?service=parasut') . '
				<button type="submit" class="pg-button pg-button-sm pg-button-fill"' . ($can_seal ? '' : ' disabled') . '>
					<i class="bi bi-plug me-1" aria-hidden="true"></i>' . h(is_array($connection) ? lang('Connect again') : lang('Connect')) . '</button>
				<div class="pg-field-help">' . h(lang('Paraşüt asks you to sign in and to allow the application, then brings you back here.')) . '</div>
			</form>'
		: '';

	return '
			<div class="pg-field-label mb-3">' . h(lang('A client from the Developer Portal')) . '</div>
			' . (($hint === '') ? '' : '<p class="pg-field-help mt-0">' . h($hint) . '</p>') . '
			' . connections_app_form('parasut', $provider, $app, (is_array($draft) && ($draft['provider'] === 'parasut')) ? $draft : null, $can_seal, $redirect_uri, 'parasut') . '
			' . $connect;

}

/* Why a provider's application cannot connect yet; '' when it can. */

function connections_app_hint($app) {

	$option_invalid = is_array($app) && isset($app['options_valid']) && !$app['options_valid'];

	if (pg_connect_app_ready($app)) {
		$hint = '';
	} elseif ($option_invalid) {
		$hint = lang('The directory (tenant) must be common, organizations, consumers, a domain name or a directory ID.');
	} elseif (is_array($app) && !$app['enabled']) {
		$hint = lang('Connections through this application are off. Turn them on with the switch below.');
	} else {
		$hint = lang('Set up the application below first.');
	}

	return $hint;

}

/* A provider's application: the redirect address, the client and its
   options, saved by save_app. $return_service is the service page the save
   returns to ('' in the provider's drawer). */

function connections_app_form($provider_key, $provider, $app, $provider_draft, $can_seal, $redirect_uri, $return_service = '') {

	$ready = pg_connect_app_ready($app);

	$option_fields = '';

	foreach ($provider['options'] as $option_key => $option) {

		if (is_array($provider_draft) && isset($provider_draft['options'][$option_key])) {
			$value = (string) $provider_draft['options'][$option_key];
		} else {
			$value = (is_array($app) && isset($app['options'][$option_key])) ? (string) $app['options'][$option_key] : (string) $option['default'];
		}

		$option_bad = is_array($provider_draft) && ($provider_draft['invalid'] === $option_key);

		$option_fields .= '
			<div>
				<label class="pg-field-label" for="option_' . h($provider_key . '_' . $option_key) . '">' . h($option['label']) . '</label>
				<input type="text" class="pg-input' . ($option_bad ? ' is-invalid' : '') . '" id="option_' . h($provider_key . '_' . $option_key) . '"
					name="option_' . h($option_key) . '" value="' . h($value) . '" maxlength="100" autocomplete="off"' . ($option_bad ? ' aria-invalid="true"' : '') . '>
				<div class="pg-field-help">' . h($option['help']) . '</div>
			</div>';

	}

	$setup_steps = '';

	foreach ($provider['setup'] as $step) {
		$setup_steps .= '<li>' . h($step) . '</li>';
	}

	// The Sign in with Google application's secret counts as stored: saving
	// the form unchanged keeps it (pg_connect_app_save()).
	$secret_stored = is_array($app) && $app['secret_stored'];

	$client_id_value = is_array($provider_draft) ? $provider_draft['client_id'] : (is_array($app) ? $app['client_id'] : '');

	$client_id_bad = is_array($provider_draft) && ($provider_draft['invalid'] === 'client_id');

	$enabled_checked = is_array($provider_draft) ? $provider_draft['enabled'] : (!is_array($app) || $app['enabled']);

	$can_fall_back = ($provider_key === 'google') && is_array($app) && ($app['source'] === 'connect') && (pg_signin_google_app() !== null);

	$field_id = function ($name) use ($provider_key) {
		return h($name . '_' . $provider_key);
	};

	$copy_status = '<div class="pg-field-help connections-copy-status" role="status" aria-live="polite" data-copied="' . h(lang('Copied')) . '" data-refused="' . h(lang('The browser did not let the text be copied. Select it and copy it from here.')) . '"></div>';

	// On Google's and Microsoft's pages both return addresses are listed:
	// Sign in with the provider comes back to its own script, the connected
	// accounts to connect.php, and the provider refuses an address its
	// application does not list.
	$addresses = (($return_service !== '') && in_array($provider_key, array('google', 'microsoft'), true))
		? pg_google_cloud_redirect_addresses($provider_key)
		: array();

	if (count($addresses) > 1) {

		$redirect_html = '
			<div>
				<div class="pg-field-label">' . h(($provider_key === 'google') ? lang('Redirect addresses to add in Google Cloud') : lang('Redirect addresses to add to the Microsoft application')) . '</div>
				<p class="pg-field-help mt-0">' . h(($provider_key === 'google')
					? ((count($addresses) > 2) ? lang('Add every address to the application\'s OAuth client in Google Cloud, under Authorized redirect URIs:') : lang('Add both addresses to the application\'s OAuth client in Google Cloud, under Authorized redirect URIs:'))
					: ((count($addresses) > 2) ? lang('Add every address to the Microsoft application as Web redirect URIs:') : lang('Add both addresses to the Microsoft application as Web redirect URIs:'))) . '</p>';

		foreach ($addresses as $index => $address) {
			$redirect_html .= '
				<div class="d-flex align-items-center gap-2 mt-2">
					<input type="text" class="pg-input flex-grow-1 min-w-0" id="' . $field_id('redirect_' . ($index + 1)) . '" value="' . h($address) . '" readonly aria-label="' . h(lang('Redirect address')) . '">
					<button type="button" class="pg-button pg-button-quiet pg-button-sm connections-copy" data-target="' . $field_id('redirect_' . ($index + 1)) . '">
						<i class="bi bi-clipboard me-1" aria-hidden="true"></i>' . h(lang('Copy')) . '</button>
				</div>
				' . $copy_status;
		}

		$redirect_html .= '
				<p class="pg-field-help mb-0">' . h((count($addresses) > 2)
					? lang('Every address must be added: signing in comes back to the host the visitor opened the site on, connecting an account to the site address.')
					: lang('Both must be added: signing in and connecting an account come back to different addresses.')) . '</p>
			</div>';

	} else {

		$redirect_html = '
			<div>
				<label class="pg-field-label" for="' . $field_id('redirect') . '">' . h(lang('Redirect address')) . '</label>
				<div class="d-flex align-items-center gap-2">
					<input type="text" class="pg-input flex-grow-1 min-w-0" id="' . $field_id('redirect') . '" value="' . h($redirect_uri) . '" readonly>
					<button type="button" class="pg-button pg-button-quiet pg-button-sm connections-copy" data-target="' . $field_id('redirect') . '">
						<i class="bi bi-clipboard me-1" aria-hidden="true"></i>' . h(lang('Copy')) . '</button>
				</div>
				<div class="pg-field-help connections-copy-status" role="status" aria-live="polite" data-copied="' . h(lang('Copied')) . '" data-refused="' . h(lang('The browser did not let the text be copied. Select it and copy it from here.')) . '"></div>
				' . (!empty($provider['redirect_help']) ? '<div class="pg-field-help">' . h($provider['redirect_help']) . '</div>' : '') . '
			</div>';

	}

	// A provider connected from a pasted refresh token (Amazon) has no return
	// address to register.
	if (pg_connect_pasted($provider)) {
		$redirect_html = '';
	}

	// Further values the provider's own console asks for (eBay: the address
	// of its account deletion notices and their verification token).
	foreach ((isset($provider['copy_values']) ? (array) $provider['copy_values'] : array()) as $copy_key => $copy) {

		if ((string) $copy['value'] === '') {
			continue;
		}

		$redirect_html .= '
			<div>
				<label class="pg-field-label" for="' . $field_id('copy_' . $copy_key) . '">' . h($copy['label']) . '</label>
				<div class="d-flex align-items-center gap-2">
					<input type="text" class="pg-input flex-grow-1 min-w-0" id="' . $field_id('copy_' . $copy_key) . '" value="' . h($copy['value']) . '" readonly>
					<button type="button" class="pg-button pg-button-quiet pg-button-sm connections-copy" data-target="' . $field_id('copy_' . $copy_key) . '">
						<i class="bi bi-clipboard me-1" aria-hidden="true"></i>' . h(lang('Copy')) . '</button>
				</div>
				' . $copy_status . '
				' . (!empty($copy['help']) ? '<div class="pg-field-help">' . h($copy['help']) . '</div>' : '') . '
			</div>';

	}

	// On a service's page Save is the one filled button and Save and try
	// checks the site's accounts after the save; in the drawer Connect is.
	$buttons = ($return_service !== '')
		? '<button type="submit" name="submit_save" class="pg-button pg-button-sm pg-button-fill"' . ($can_seal ? '' : ' disabled') . '>' . h(lang('Save')) . '</button>
				<button type="submit" name="submit_try" value="1" class="pg-button pg-button-sm pg-button-quiet"' . ($can_seal ? '' : ' disabled') . '>' . h(lang('Save and try')) . '</button>'
		: '<button type="submit" name="submit_save" class="pg-button pg-button-sm pg-button-quiet"' . ($can_seal ? '' : ' disabled') . '>' . h(lang('Save')) . '</button>';

	return '
		<form method="post" action="connections.php" class="connections-app-form">
			' . get_token_field() . '
			<input type="hidden" name="connections_action" value="save_app">
			<input type="hidden" name="provider" value="' . h($provider_key) . '">
			' . (($return_service !== '') ? '<input type="hidden" name="connections_return" value="' . h($return_service) . '">' : '') . '
			<div class="d-flex align-items-center gap-3">
				<input type="checkbox" class="pg-switch" role="switch" name="enabled" value="1" id="' . $field_id('enabled') . '"' . ($enabled_checked ? ' checked' : '') . '>
				<label class="pg-text-2" for="' . $field_id('enabled') . '">' . h(lang('Connections through this application are allowed')) . '</label>
			</div>
			' . ((is_array($app) && ($app['source'] === 'signin'))
				? '<div class="alert theme-info small py-3 mb-0">' . h(lang('Google features use the Sign in with Google application now, as no application of their own is saved. Add both redirect addresses to it in Google Cloud, or save an application of their own here.')) . '</div>'
				: '') . '
			' . ($ready
				? '<details><summary class="pg-text-2">' . h(lang('How to set it up')) . '</summary><ol class="pg-text-2 ps-5 mt-3 mb-0">' . $setup_steps . '</ol></details>'
				: '<ol class="pg-text-2 ps-5 mb-0">' . $setup_steps . '</ol>') . '
			' . $redirect_html . '
			' . ((($provider_key === 'parasut') && ($return_service !== '')) ? parasut_environment_field_html(parasut_environment(), is_array(parasut_devhub_connection())) : '') . '
			<div>
				<label class="pg-field-label" for="' . $field_id('client_id') . '">' . h(lang('Client ID')) . '</label>
				<input type="text" class="pg-input' . ($client_id_bad ? ' is-invalid' : '') . '" id="' . $field_id('client_id') . '" name="client_id"
					value="' . h($client_id_value) . '" maxlength="255" autocomplete="off"' . ($client_id_bad ? ' aria-invalid="true"' : '') . '>
			</div>
			<div>
				<label class="pg-field-label" for="' . $field_id('client_secret') . '">' . h(lang('Client secret')) . '</label>
				<input data-pg-secret type="password" class="pg-input" id="' . $field_id('client_secret') . '" name="client_secret"
					value="" autocomplete="new-password"
					placeholder="' . h($secret_stored ? lang('Stored. Leave empty to keep it.') : '') . '">
				' . ((is_array($provider_draft) && $provider_draft['had_secret'])
					? '<div class="pg-field-help pg-field-error">' . h(lang('The secret you entered was not saved. Enter it again.')) . '</div>'
					: '') . '
			</div>
			' . $option_fields . '
			<div class="d-flex flex-wrap align-items-center gap-3">
				' . $buttons . '
				<a class="pg-button pg-button-sm pg-button-quiet" href="' . h($provider['console_url']) . '" target="_blank" rel="noopener">
					<i class="bi bi-box-arrow-up-right me-1" aria-hidden="true"></i>' . h(lang(array('string' => 'Open the {var:1} console', 'vars' => $provider['label']))) . '</a>
				' . ($can_fall_back
					? '<button type="button" class="pg-button pg-button-sm pg-button-quiet connections-action" data-action="remove_app" data-id="0"
						data-confirm="' . h(lang('The application saved here is removed and Google features use the Sign in with Google application above again. Connected accounts stay.')) . '">
						<i class="bi bi-arrow-counterclockwise me-1" aria-hidden="true"></i>' . h(lang('Use the Sign in with Google application')) . '</button>'
					: '') . '
			</div>
		</form>';

}

/* The provider's application on an account service's own page, while it
   is missing (pg_connections_screen_app_here()): the provider page's form,
   saved to the same place by save_app, which comes back to this page. Once
   it is ready the card is gone and Status connects the account. */

function connections_app_card($page_id, $provider_key, $provider, $app, $provider_draft, $can_seal, $redirect_uri) {

	$hint = connections_app_hint($app);

	return '
		<section class="pg-card p-5 mb-6" id="connections-app" aria-labelledby="connections-page-app">
			<div class="d-flex flex-wrap align-items-center gap-3 mb-1">
				<h2 class="pg-title-section mb-0" id="connections-page-app">' . h(lang('Application')) . '</h2>
				<span class="pg-pill pg-tone-gray">' . h((is_array($app) && !$app['enabled']) ? lang('Off') : lang('Not set up')) . '</span>
			</div>
			<p class="pg-card-sub mb-4">' . h(lang(array('string' => 'The {var:1} application the site connects its accounts through.', 'vars' => $provider['label']))) . '</p>
			' . (($hint === '') ? '' : '<p class="pg-field-help mt-0">' . h($hint) . '</p>') . '
			' . connections_app_form($provider_key, $provider, $app, $provider_draft, $can_seal, $redirect_uri, $page_id) . '
		</section>';

}

/* A provider's accounts as list items: purposes, when connected and last
   used, the last error, and Check or Connect again and Disconnect. */

function connections_account_items($provider_key, $accounts, $connect_purpose, $ready) {

	$account_rows = '';

	foreach ($accounts as $account) {

		$purpose_labels = array();

		foreach ($account['purposes'] as $purpose_key) {
			$purpose = pg_connect_purpose($purpose_key);
			$purpose_labels[] = is_array($purpose) ? $purpose['label'] : $purpose_key;
		}

		$meta = array(
			lang(array('string' => 'Connected on {var:1}', 'vars' => get_absolute_time(array('timestamp' => (int)$account['created_timestamp'], 'type' => 'date', 'format' => 'plain_text')))),
			lang('Last used') . ' ' . connections_ago($account['last_used_timestamp']),
		);

		$account_rows .= '
			<li class="list-group-item px-0 py-4">
				<div class="d-flex align-items-start gap-3">
					<i class="bi bi-person-circle fs-lg opacity-75" aria-hidden="true"></i>
					<div class="flex-grow-1 min-w-0">
						<div class="d-flex flex-wrap align-items-center column-gap-3 row-gap-1">
							<span class="fw-semibold text-break">' . pg_connections_screen_address_html($account['label']) . '</span>
							' . connections_status_badge($account['status'], $account['last_error']) . '
						</div>
						<div class="pg-text-meta">' . h(implode(' · ', $purpose_labels)) . '</div>
						<div class="pg-text-meta">' . h(implode(' · ', $meta)) . '</div>
						' . (($account['last_error'] !== '')
							? '<div class="alert theme-warning small py-3 mt-2 mb-0 text-break">' . connections_error_html($account['last_error'], $provider_key) . '</div>'
							: '') . '
						<div class="d-flex flex-wrap gap-3 mt-3">
							' . (connections_account_connects_again($account)
								? '<button type="button" class="pg-button pg-button-sm pg-button-quiet connections-connect"
									data-provider="' . h($provider_key) . '" data-purpose="' . h($connect_purpose) . '" data-connection="' . $account['id'] . '"' . ($ready ? '' : ' disabled') . '>
									<i class="bi bi-arrow-repeat me-1" aria-hidden="true"></i>' . h(lang('Connect again')) . '</button>'
								: '<button type="button" class="pg-button pg-button-sm pg-button-quiet connections-action"
									data-action="check" data-id="' . $account['id'] . '">
									<i class="bi bi-activity me-1" aria-hidden="true"></i>' . h(lang('Check')) . '</button>') . '
							<button type="button" class="pg-button pg-button-sm pg-button-danger connections-action"
								data-action="disconnect" data-id="' . $account['id'] . '"
								data-confirm="' . h(pg_mail_account_disconnect_confirm($account['label'], pg_mail_account_uses($account['id']))) . '">
								<i class="bi bi-x-circle me-1" aria-hidden="true"></i>' . h(lang('Disconnect')) . '</button>
						</div>
					</div>
				</div>
			</li>';

	}

	return $account_rows;

}

/* Connecting a provider's account from a refresh token its owner copied
   from the provider's console (pg_connect_paste(), Amazon): a password
   field and Connect, posted to connect.php, which tries the token at once.
   Pasting a token again for an account already connected replaces it. */

function connections_paste_form($provider_key, $provider, $connect_purpose, $enabled, $return, $id_suffix) {

	$field = 'connections_paste_' . $provider_key . '_' . $id_suffix;

	return '
		<form method="post" action="connect.php" class="connections-paste-form">
			' . pg_connect_start_fields($provider_key, $connect_purpose, $return) . '
			<label class="pg-field-label" for="' . h($field) . '">' . h(lang('Refresh token')) . '</label>
			<div class="d-flex flex-wrap align-items-center gap-2">
				<input data-pg-secret type="password" class="pg-input flex-grow-1 min-w-0" id="' . h($field) . '" name="refresh_token" value="" maxlength="2048"
					autocomplete="new-password" spellcheck="false" required aria-describedby="' . h($field) . '-help"' . ($enabled ? '' : ' disabled') . '>
				<button type="submit" class="pg-button pg-button-sm pg-button-quiet"' . ($enabled ? '' : ' disabled') . '>
					<i class="bi bi-plus-lg me-1" aria-hidden="true"></i>' . h(lang(array('string' => 'Connect a {var:1} account', 'vars' => $provider['label']))) . '</button>
			</div>
			<div class="pg-field-help" id="' . h($field) . '-help">' . h(lang('The refresh token the provider showed when you authorized the application. It is tried at once, stored encrypted and never shown again; paste a new one to connect the account again.')) . '</div>
		</form>';

}

/* A provider's drawer: its application and its accounts, with the buttons
   that connect, check and end them. */

function connections_provider_drawer($provider_key, $provider, $app, $accounts, $provider_draft, $can_seal, $redirect_uri) {

	$ready = pg_connect_app_ready($app);

	// What connecting asks for: the base account, or for a provider that is
	// only of use to one feature (GitHub: channel links) that feature's
	// permission, so the account is not connected without it.
	$connect_purpose = !empty($provider['connect_purpose']) ? (string) $provider['connect_purpose'] : 'account';

	$account_rows = connections_account_items($provider_key, $accounts, $connect_purpose, $ready);
	$pasted = pg_connect_pasted($provider);

	$app_form = connections_app_form($provider_key, $provider, $app, $provider_draft, $can_seal, $redirect_uri);
	$hint = connections_app_hint($app);

	$app_pill = connections_app_pill($app, $accounts, $provider);

	$sub = lang('Account provider') . (count($accounts) ? ' · ' . lang(array('string' => '{var:1} connected', 'vars' => pg_format_number(count($accounts), 0))) : '');

	return '
		<dialog class="drawer drawer-end connections-drawer" id="connections-' . h($provider_key) . '" aria-labelledby="connections-' . h($provider_key) . '-title"' . (is_array($provider_draft) ? ' data-open="1"' : '') . '>
			<div class="drawer-header">
				<span class="pg-icon-tile pg-icon-tile-lg pg-tone-blue" aria-hidden="true"><i class="bi ' . h($provider['icon']) . '"></i></span>
				<div class="connections-drawer-head">
					<h2 class="pg-title-status mb-0" id="connections-' . h($provider_key) . '-title" lang="en">' . h($provider['label']) . '</h2>
					<div class="pg-text-meta">' . h($sub) . '</div>
				</div>
				<button type="button" class="pg-icon-button" data-bs-dismiss="drawer" aria-label="' . h(lang('Close')) . '" title="' . h(lang('Close')) . '"><i class="bi bi-x-lg" aria-hidden="true"></i></button>
			</div>
			<div class="drawer-body">
				<section class="pg-report-section">
					<h3 class="pg-report-section-title d-flex align-items-center gap-3">' . h(lang('Application')) . ' ' . $app_pill . '</h3>
					' . (($hint === '') ? '' : '<p class="pg-field-help mt-0">' . h($hint) . '</p>') . '
					' . $app_form . '
				</section>
				<section class="pg-report-section">
					<h3 class="pg-report-section-title">' . h(lang('Connected accounts')) . '<span class="pg-count">' . count($accounts) . '</span></h3>
					' . (($account_rows !== '')
						? '<ul class="list-group list-group-flush mb-0">' . $account_rows . '</ul>'
						: '<p class="pg-text-2 mb-0">' . h(lang(array('string' => 'No {var:1} account is connected.', 'vars' => $provider['label']))) . '</p>') . '
					' . ($pasted ? '<div class="mt-4">' . connections_paste_form($provider_key, $provider, $connect_purpose, $ready && $can_seal, 'connections.php#connections-' . $provider_key, 'drawer') . '</div>' : '') . '
				</section>
			</div>
			<div class="drawer-footer">
				' . ($pasted ? '' : '<button type="button" class="pg-button pg-button-fill connections-connect"
					data-provider="' . h($provider_key) . '" data-purpose="' . h($connect_purpose) . '" data-connection="0"' . (($ready && $can_seal) ? '' : ' disabled') . '>
					<i class="bi bi-plus-lg me-1" aria-hidden="true"></i>' . h(lang(array('string' => 'Connect a {var:1} account', 'vars' => $provider['label']))) . '</button>') . '
				<button type="button" class="pg-button pg-button-quiet" data-bs-dismiss="drawer">' . h(lang('Close')) . '</button>
			</div>
		</dialog>';

}

/* A service's own page, its cards in pg_connections_screen_page_cards()'s
   order. "Status": its state, the accounts it stands on and their last
   error where one is stored, Connect again and Disconnect for the site's
   accounts, and the one place of its settings. "Connection details": the
   application of a provider whose page this is ($page['details']). "Where
   it is used", read from the registry, with $page['note'] under it. Then
   the card of what the service holds ($page['own']: GitHub's repository
   links). A service whose settings are still elsewhere has only Status and
   Where it is used. */

function connections_service_page($id, $service, $row, $tile, $facts, $providers, $provider_apps, $can_seal, $page) {

	$state = isset($service['state']) ? $service['state'] : null;
	$accounts = pg_connections_screen_accounts_for($state, $facts['accounts']);
	$extra = '';

	$facts_html = '<dt>' . h(lang('Status')) . '</dt><dd>' . connections_row_pill($row) . '</dd>';

	if ($row['state'] === 'none') {
		$facts_html .= '<dt>' . h(lang('Why it shows no state')) . '</dt><dd>' . h(lang($service['no_state'])) . '</dd>';
	}

	if (pg_connections_screen_keeps_errors($state)) {

		$provider_key = (string) $state['provider'];
		$ready = isset($provider_apps[$provider_key]) && pg_connect_app_ready($provider_apps[$provider_key]);
		$account_rows = '';

		foreach ($accounts as $account) {

			$buttons = '';

			// Only the site's own accounts are reconnected or ended here; a
			// person's own account is theirs.
			if ($account['user_id'] === 0) {
				$buttons = '
					<div class="d-flex flex-wrap gap-3 mt-3">
						' . (connections_account_connects_again($account)
							? '<button type="button" class="pg-button pg-button-sm pg-button-quiet connections-connect" data-provider="' . h($provider_key) . '"
								data-purpose="' . h($state['purpose']) . '" data-connection="' . $account['id'] . '"' . (($ready && $can_seal) ? '' : ' disabled') . '>
								<i class="bi bi-arrow-repeat me-1" aria-hidden="true"></i>' . h(lang('Connect again')) . '</button>'
							: '') . '
						<button type="button" class="pg-button pg-button-sm pg-button-danger connections-action"
							data-action="disconnect" data-id="' . $account['id'] . '"
							data-confirm="' . h(pg_mail_account_disconnect_confirm($account['label'], pg_mail_account_uses($account['id']))) . '">
							<i class="bi bi-x-circle me-1" aria-hidden="true"></i>' . h(lang('Disconnect')) . '</button>
					</div>';
			} else {
				$buttons = '<div class="pg-text-meta">' . h(lang('A person\'s own account: they connect it again.')) . '</div>';
			}

			$account_rows .= '
				<div class="pg-card-inner-row d-block">
					<div class="d-flex flex-wrap align-items-center column-gap-3 row-gap-1">
						<span class="fw-semibold text-break">' . pg_connections_screen_address_html($account['label']) . '</span>
						' . connections_status_badge($account['status'], $account['last_error']) . '
					</div>
					' . $buttons . '
				</div>';

		}

		$error = pg_connections_screen_last_error($accounts);

		$extra = '
			<div class="mt-4">
				<div class="pg-field-label">' . h(lang('Account')) . '</div>
				' . (($account_rows !== '')
					? '<div class="pg-card-inner connections-list">' . $account_rows . '</div>'
					: '<div class="pg-text-2">' . h(lang('None connected')) . '</div>') . '
			</div>
			<div class="mt-4">
				<div class="pg-field-label">' . h(lang('Last error')) . '</div>
				' . (($error !== '')
					? '<div class="alert theme-warning small py-3 mb-0 text-break">' . connections_error_html($error, $provider_key) . '</div>'
					: '<div class="pg-text-2">' . h(lang('No error on file')) . '</div>') . '
			</div>';

		if ($page['details'] !== '') {
			// The application is set up on this page, so its accounts are
			// connected here too.
			$extra .= '
			<div class="mt-4">
				<button type="button" class="pg-button pg-button-sm pg-button-quiet connections-connect" data-provider="' . h($provider_key) . '"
					data-purpose="' . h($state['purpose']) . '" data-connection="0"' . (($ready && $can_seal) ? '' : ' disabled') . '>
					<i class="bi bi-plus-lg me-1" aria-hidden="true"></i>' . h(lang(array('string' => 'Connect a {var:1} account', 'vars' => $providers[$provider_key]['label']))) . '</button>
			</div>';
		} elseif (in_array('app', $page['cards'], true)) {
			// The application is asked on this page, below.
			$extra .= '
			<p class="pg-text-meta mt-4 mb-0">' . h(lang('Set up the application below first.')) . ' <a href="#connections-app">' . h(lang('Application')) . '</a></p>';
		} elseif (in_array('backups', $page['cards'], true)) {
			// A drive's page connects its account for backups itself, in
			// Status below: one answer, not a pointer beside it.
		} elseif (isset($providers[$provider_key]) && in_array($provider_key, pg_connections_screen_page_providers(), true)) {
			// Nothing on this page connects the account: the provider's page does.
			$extra .= '
			<p class="pg-text-meta mt-4 mb-0">' . h(lang(array('string' => 'Accounts are connected on the {var:1} page of Connections, where its application is set up.', 'vars' => $providers[$provider_key]['label']))) . '
				<a href="' . h(pg_connections_screen_page_url(array_search($provider_key, pg_connections_screen_page_providers(), true))) . '">' . h(lang('Connections')) . ' › ' . h($providers[$provider_key]['label']) . '</a></p>';
		} elseif (isset($providers[$provider_key])) {
			$extra .= '
			<p class="pg-text-meta mt-4 mb-0">' . h(lang(array('string' => 'Accounts are connected in the {var:1} panel of the Connections list.', 'vars' => $providers[$provider_key]['label']))) . '
				<a href="connections.php#connections-' . h($provider_key) . '">' . h(lang('Connections')) . ' › ' . h($providers[$provider_key]['label']) . '</a></p>';
		}

	}

	$on_card = (substr($service['place'], 0, 1) === '#');

	$extra .= $page['status_extra'];

	// Where its settings are, unless they are on this page.
	$place = (($page['details'] !== '') || $page['here']) ? '' : '
			<div class="mt-5">
				<p class="pg-text-2 mb-1">' . h($on_card
					? lang('This service\'s settings are on its card in Site Settings; here only its state is shown.')
					: lang('This service\'s settings are on a screen of their own; here only its state is shown.')) . '</p>
				<p class="pg-text-meta mb-3">' . h($row['line']) . '</p>
				<a class="pg-button pg-button-sm pg-button-quiet" href="' . h($row['url']) . '">' . h(lang('Open its settings')) . ' <i class="bi bi-box-arrow-up-right ms-1" aria-hidden="true"></i></a>
			</div>';

	// The use's row leads to where it is set up: the card below on this
	// page, else the place of its settings; with no card the viewer may
	// open, it is no link.
	$use_inner = '
					<span class="connections-row-main">
						<span class="connections-row-name">' . h($row['uses']) . '</span>
						<span class="pg-text-meta d-block">' . h(($page['own'] !== '') ? lang('On this page') : $row['line']) . '</span>
					</span>
					<span class="connections-row-side">' . connections_row_pill($row) . '</span>';

	if ($page['uses'] !== '') {
		$use_row = $page['uses'];
	} elseif ($page['own'] !== '') {
		$use_row = '<a class="pg-card-inner-row connections-row" href="#connections-repositories">' . $use_inner . '
					<i class="bi bi-chevron-right connections-row-chevron" aria-hidden="true"></i></a>';
	} elseif ($page['details'] !== '') {
		$use_row = '<div class="pg-card-inner-row connections-row">' . $use_inner . '</div>';
	} else {
		$use_row = '<a class="pg-card-inner-row connections-row" href="' . h($row['url']) . '">' . $use_inner . '
					<i class="bi bi-chevron-right connections-row-chevron" aria-hidden="true"></i></a>';
	}

	$cards = array(
		'status' => '
		<section class="pg-card p-5 mb-6" aria-labelledby="connections-page-status">
			<div class="d-flex align-items-center gap-3 mb-4">
				' . $tile . '
				<h2 class="pg-title-section mb-0" id="connections-page-status">' . h(lang('Status')) . '</h2>
			</div>
			<dl class="pg-kv mb-0">' . $facts_html . '</dl>' . $extra . $place . '
		</section>',
		'app' => isset($page['app']) ? $page['app'] : '',
		'details' => $page['details'],
		'uses' => '
		<section class="pg-card p-5 mb-6" aria-labelledby="connections-page-uses">
			<h2 class="pg-title-section mb-4" id="connections-page-uses">' . h(lang('Where it is used')) . '</h2>
			<div class="pg-card-inner connections-list">
				' . $use_row . '
			</div>' . $page['note'] . '
		</section>',
		'repositories' => $page['own'],
	);

	$html = '';

	foreach ($page['cards'] as $card) {
		$html .= isset($cards[$card]) ? $cards[$card] : '';
	}

	return $html;

}

/* An account provider's own page (Google, Microsoft): "Status" with the
   application's state and every account of the site's own, "Connection
   details" with the application, its redirect addresses and, on Google's,
   the APIs to turn on and Google's verification warning, then "Where it is
   used": each service of the registry the provider serves, linking to its
   page. */

function connections_provider_page($provider_key, $provider, $row, $app, $accounts, $uses, $rows, $registry, $details, $can_seal, $mail_part = '') {

	$ready = pg_connect_app_ready($app);
	$connect_purpose = !empty($provider['connect_purpose']) ? (string) $provider['connect_purpose'] : 'account';

	$app_pill = connections_app_pill($app, $accounts, $provider);

	$account_rows = connections_account_items($provider_key, $accounts, $connect_purpose, $ready && $can_seal);
	$hint = connections_app_hint($app);

	$html = '
		<section class="pg-card p-5 mb-6" aria-labelledby="connections-page-status">
			<div class="d-flex align-items-center gap-3 mb-4">
				<span class="pg-icon-tile pg-icon-tile-lg pg-tone-blue" aria-hidden="true"><i class="bi ' . h($provider['icon']) . '"></i></span>
				<h2 class="pg-title-section mb-0" id="connections-page-status">' . h(lang('Status')) . '</h2>
			</div>
			<dl class="pg-kv mb-0">
				<dt>' . h(lang('Status')) . '</dt><dd>' . connections_row_pill($row) . '</dd>
				<dt>' . h(lang('Application')) . '</dt><dd>' . $app_pill . '</dd>
			</dl>
			' . (($hint === '') ? '' : '<p class="pg-field-help mt-3 mb-0">' . h($hint) . '</p>') . '
			<div class="mt-4">
				<div class="pg-field-label">' . h(lang('Connected accounts')) . '<span class="pg-count">' . count($accounts) . '</span></div>
				' . (($account_rows !== '')
					? '<ul class="list-group list-group-flush mb-0">' . $account_rows . '</ul>'
					: '<p class="pg-text-2 mb-0">' . h(lang(array('string' => 'No {var:1} account is connected.', 'vars' => $provider['label']))) . '</p>') . '
			</div>
			<div class="mt-4">
				<button type="button" class="pg-button pg-button-sm pg-button-quiet connections-connect"
					data-provider="' . h($provider_key) . '" data-purpose="' . h($connect_purpose) . '" data-connection="0"' . (($ready && $can_seal) ? '' : ' disabled') . '>
					<i class="bi bi-plus-lg me-1" aria-hidden="true"></i>' . h(lang(array('string' => 'Connect a {var:1} account', 'vars' => $provider['label']))) . '</button>
			</div>
			' . $mail_part . '
		</section>';

	$html .= $details;

	$use_rows = '';

	foreach ($uses as $id) {
		$use_rows .= '
				<a class="pg-card-inner-row connections-row" href="' . h(pg_connections_screen_page_url($id)) . '">
					<span class="connections-row-main">
						<span class="connections-row-name">' . h($rows[$id]['name']) . '</span>
						<span class="pg-text-meta d-block">' . h($rows[$id]['uses']) . '</span>
					</span>
					<span class="connections-row-side">' . connections_row_pill($rows[$id]) . '</span>
					<i class="bi bi-chevron-right connections-row-chevron" aria-hidden="true"></i>
				</a>';
	}

	$html .= '
		<section class="pg-card p-5 mb-6" aria-labelledby="connections-page-uses">
			<h2 class="pg-title-section mb-4" id="connections-page-uses">' . h(lang('Where it is used')) . '</h2>
			' . (($use_rows !== '')
				? '<div class="pg-card-inner connections-list">' . $use_rows . '</div>'
				: '<p class="pg-text-2 mb-0">' . h(lang('No feature you may open uses it.')) . '</p>') . '
		</section>';

	return $html;

}

/* Connect an account for mailboxes, in Status on Google's and Microsoft's
   pages (purpose mail_read): the Mailboxes card and a box's form lead
   here. Which account a mailbox uses stays the box's setting. The
   connection returns to $return: the settings page the person came from,
   else this page. */

function connections_mail_part($provider_key, $accounts, $ready, $return) {

	$count = 0;

	foreach ($accounts as $account) {
		if (in_array('mail_read', (array) $account['purposes'], true)) {
			$count++;
		}
	}

	return '
			<div class="mt-5" id="connections-mail">
				<div class="pg-field-label">' . h(lang('Mailboxes')) . '<span class="pg-count">' . $count . '</span></div>
				<p class="pg-text-2 mb-3">' . h(lang('Mailboxes read their e-mail through an account connected for them; which account a mailbox uses is chosen in its form in Site Settings › E-mail › Mailboxes.')) . '</p>
				<div class="d-flex flex-wrap align-items-center gap-3">
					<button type="button" class="pg-button pg-button-sm pg-button-quiet connections-connect"
						data-provider="' . h($provider_key) . '" data-purpose="mail_read" data-connection="0" data-return="' . h($return) . '"' . ($ready ? '' : ' disabled') . '>
						<i class="bi bi-envelope me-1" aria-hidden="true"></i>' . h(lang('Connect an account for mailboxes')) . '</button>
					<a class="pg-text-2" href="settings_mailboxes.php#pgset-ws-mail">' . h(lang('Mailboxes')) . ' <i class="bi bi-box-arrow-up-right" aria-hidden="true"></i></a>
				</div>
			</div>';

}

/* Connect an account for backups, in Status on Google Drive's, OneDrive's
   and Dropbox's pages (purpose backup): the Backups card leads here. Which
   account and folder a destination uses stays the card's setting. The
   connection returns to $return: the Backups card when the person came
   from it, else this page. */

function connections_backup_part($provider_key, $provider_label, $ready, $return) {

	return '
			<div class="mt-5" id="connections-backup">
				<div class="pg-field-label">' . h(lang('Backups')) . '</div>
				<p class="pg-text-2 mb-3">' . h(lang('The automatic backup sends its remote copy through an account connected for backups; which account and folder it uses is chosen on the Backups card in Site Settings › Updates and maintenance.')) . '</p>
				<div class="d-flex flex-wrap align-items-center gap-3">
					<button type="button" class="pg-button pg-button-sm pg-button-quiet connections-connect"
						data-provider="' . h($provider_key) . '" data-purpose="backup" data-connection="0" data-return="' . h($return) . '"' . ($ready ? '' : ' disabled') . '>
						<i class="bi bi-archive me-1" aria-hidden="true"></i>' . h(lang(array('string' => 'Connect a {var:1} account for backups', 'vars' => $provider_label))) . '</button>
					<a class="pg-text-2" href="settings_maintenance.php#pgset-backup">' . h(lang('Backups')) . ' <i class="bi bi-box-arrow-up-right" aria-hidden="true"></i></a>
				</div>
			</div>';

}

/* The Sign in with Google application on Google's page: its client ID and
   secret (config.oauth_google_*, the columns it always had), saved by
   signin_google_save. The secret is shown back in the field as it was on
   the sign-in settings, and an empty field clears it; the return address
   is google_auth.php, listed among the redirect addresses below. */

function connections_signin_google_part() {

	$app = pg_signin_google_app();
	$client_id = is_array($app) ? $app['client_id'] : '';
	$client_secret = is_array($app) ? $app['client_secret'] : '';
	$ready = is_array($app) && ($client_secret !== '');

	if ($ready) {
		$pill = '<span class="pg-pill pg-tone-teal">' . h(lang('Ready')) . '</span>';
	} else {
		$pill = '<span class="pg-pill pg-tone-gray">' . h(lang('Not set up')) . '</span>';
	}

	return '
			<div id="connections-signin">
				<div class="d-flex flex-wrap align-items-center gap-3 mb-1">
					<h3 class="pg-group-label mb-0">' . h(lang('Sign in with Google application')) . '</h3>
					' . $pill . '
				</div>
				<p class="pg-field-help mt-0">' . h(lang('Visitors and staff sign in with this application. Whether the button is shown is switched in Site Settings › Accounts and sign-in. Google features use it too until an application of their own is saved below.')) . '</p>
				<form method="post" action="connections.php" class="connections-app-form">
					' . get_token_field() . '
					<input type="hidden" name="connections_action" value="signin_google_save">
					<div>
						<label class="pg-field-label" for="oauth_google_client_id">' . h(lang('Client ID')) . '</label>
						<input type="text" class="pg-input" id="oauth_google_client_id" name="oauth_google_client_id"
							value="' . h($client_id) . '" maxlength="255" autocomplete="off">
					</div>
					<div>
						<label class="pg-field-label" for="oauth_google_client_secret">' . h(lang('Client secret')) . '</label>
						<input data-pg-secret type="text" class="pg-input" id="oauth_google_client_secret" name="oauth_google_client_secret"
							value="' . h($client_secret) . '" maxlength="160" autocomplete="off" spellcheck="false" data-lpignore="true" data-1p-ignore="true">
						<div class="pg-field-help">' . h(lang('Shown as plain text on purpose: a password-type box invites the browser\'s password manager to overwrite it, which silently replaces the key on save.')) . '</div>
					</div>
					<div class="d-flex flex-wrap align-items-center gap-3">
						<button type="submit" class="pg-button pg-button-sm pg-button-fill">' . h(lang('Save')) . '</button>
						<a class="pg-button pg-button-sm pg-button-quiet" href="' . h(pg_settings_link('security', 'pgset-signin')) . '">
							' . h(lang('Accounts and sign-in')) . ' ›</a>
					</div>
				</form>
			</div>';

}

/* Sign in with Microsoft on Microsoft's page: it signs people in through
   the application below, the one the connected accounts use, so this part
   only says so and leads to the switch in Accounts and sign-in. */

function connections_signin_microsoft_part($ready) {

	return '
			<div id="connections-signin">
				<div class="d-flex flex-wrap align-items-center gap-3 mb-1">
					<h3 class="pg-group-label mb-0">' . h(lang(array('string' => 'Sign in with {var:1}', 'vars' => 'Microsoft'))) . '</h3>
					' . ($ready
						? '<span class="pg-pill pg-tone-teal">' . h(lang('Ready')) . '</span>'
						: '<span class="pg-pill pg-tone-gray">' . h(lang('Not set up')) . '</span>') . '
				</div>
				<p class="pg-field-help mt-0">' . h(lang('Visitors and staff sign in with the Microsoft application below. Whether the button is shown is switched in Site Settings › Accounts and sign-in.')) . '</p>
				<a class="pg-button pg-button-sm pg-button-quiet" href="' . h(pg_settings_link('security', 'pgset-signin')) . '">
					' . h(lang('Accounts and sign-in')) . ' ›</a>
			</div>';

}

/* Google's parts of "Connection details": the APIs each Google feature
   calls, read from the registry, with the page that turns each on, and
   Google's verification warning. */

function connections_google_cloud_parts($registry, $rows) {

	$in_use = array('connected' => true, 'attention' => true);
	$api_rows = '';

	foreach (pg_google_cloud_apis($registry) as $api => $entry) {

		$names = array();
		$used = false;

		foreach ($entry['features'] as $feature) {
			$names[] = isset($rows[$feature]) ? $rows[$feature]['name'] : pg_connections_screen_name($feature, $registry[$feature]);
			$used = $used || (isset($rows[$feature]) && isset($in_use[$rows[$feature]['state']]));
		}

		$api_rows .= '
				<div class="pg-card-inner-row connections-row">
					<span class="connections-row-main">
						<span class="connections-row-name" lang="en">' . h($entry['name']) . '</span>
						<span class="pg-text-meta d-block">' . h(lang(array('string' => 'Used by: {var:1}', 'vars' => implode(', ', $names)))) . '</span>
					</span>
					<span class="connections-row-side">
						' . ($used ? '<span class="pg-pill pg-tone-teal">' . h(lang('In use')) . '</span>' : '') . '
						<a class="pg-button pg-button-sm pg-button-quiet" href="' . h(pg_google_cloud_enable_url($api)) . '" target="_blank" rel="noopener noreferrer">'
							. h(lang('Turn on')) . ' <i class="bi bi-box-arrow-up-right ms-1" aria-hidden="true"></i></a>
					</span>
				</div>';

	}

	return '
			<div class="mt-5">
				<h3 class="pg-group-label mb-1">' . h(lang('APIs to turn on in the project')) . '</h3>
				<p class="pg-field-help mt-0">' . h(lang('Each Google feature calls its API in the Google Cloud project of the application; Google refuses the call until the API is turned on there.')) . '</p>
				<div class="pg-card-inner connections-list">' . $api_rows . '</div>
			</div>
			<div class="mt-5">
				<h3 class="pg-group-label mb-1">' . h(lang('Google\'s verification warning')) . '</h3>
				<ul class="pg-text-2 mb-0 ps-4"><li>' . implode('</li><li>', array_map('h', pg_google_cloud_verification_notes())) . '</li></ul>
			</div>';

}

/* The attention block: every connected account that stopped working or
   whose renewal was refused, the site's own with Connect again, a person's
   own with who reconnects it. */

$attention_rows = '';
$attention_ids = array();

foreach ($facts['accounts'] as $account) {

	if (!connections_account_connects_again($account) || !isset($providers[$account['provider']])) {
		continue;
	}

	$attention_ids[] = (int) $account['id'];

	$used_by = array();

	foreach ($registry as $service_id => $service) {
		if (isset($service['state']['kind']) && ($service['state']['kind'] === 'account') && ($service['state']['provider'] === $account['provider'])
			&& in_array($service['state']['purpose'], $account['purposes'], true)) {
			$used_by[] = pg_connections_screen_name($service_id, $service);
		}
	}

	$meta = array();

	if ($used_by) {
		$meta[] = lang(array('string' => 'Used by: {var:1}', 'vars' => implode(', ', $used_by)));
	}

	$meta[] = lang('Last used') . ' ' . connections_ago($account['last_used_timestamp']);

	$provider = $providers[$account['provider']];

	$told = ($account['status'] === 'reauth')
		? lang(array('string' => '{var:1} must be connected again', 'vars' => $account['label']))
		: lang(array('string' => 'The renewal of {var:1} was refused', 'vars' => $account['label']));

	$attention_rows .= '
		<div class="pg-card-inner-row connections-row">
			<span class="pg-icon-tile pg-icon-tile-lg pg-tone-amber" aria-hidden="true"><i class="bi ' . h($provider['icon']) . '"></i></span>
			<div class="connections-row-main">
				<div class="connections-row-name" lang="en">' . h($provider['label']) . '</div>
				<div class="pg-text-2 text-break">' . pg_connections_screen_address_html($told) . '</div>
				<div class="pg-text-meta">' . h(implode(' · ', $meta)) . '</div>
			</div>
			<div class="connections-row-side">
				' . (($account['user_id'] === 0)
					? '<button type="button" class="pg-button pg-button-sm pg-button-quiet connections-connect" data-provider="' . h($account['provider']) . '"
						data-purpose="' . h(!empty($provider['connect_purpose']) ? $provider['connect_purpose'] : 'account') . '" data-connection="' . $account['id'] . '"'
						. ((pg_connect_app_ready(isset($provider_apps[$account['provider']]) ? $provider_apps[$account['provider']] : pg_connect_app($account['provider'])) && $can_seal) ? '' : ' disabled') . '>' . h(lang('Connect again')) . '</button>'
					: '<span class="pg-text-meta">' . h(lang('A person\'s own account: they connect it again.')) . '</span>') . '
			</div>
		</div>';

}

// The block names the accounts whose bell rows lead here: drawn, it reads
// them for the person who opened the screen.
if (($page_id === '') && ($query === '') && in_array($filter, array('', 'attention'), true)) {
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/notification_records.php');
	pg_notification_record_opened('connection', $attention_ids, $user);
}

/* The groups, and the drawers their rows open. */

$groups_html = '';
$drawers = '';

foreach ($order as $group_key => $ids) {

	$states = array();

	foreach ($ids as $id) {
		$states[] = $list_rows[$id]['state'];
	}

	// The providers are the screen's own rows and never fold.
	$fold_at = ($folding && ($group_key !== 'providers')) ? pg_connections_screen_fold_at($states) : count($ids);
	$group_rows = '';

	foreach ($ids as $index => $id) {

		$row = $list_rows[$id];
		$hidden = ($index >= $fold_at) ? ' hidden' : '';

		$tile = ($row['kind'] === 'provider')
			? '<span class="pg-icon-tile pg-icon-tile-lg pg-tone-blue" aria-hidden="true"><i class="bi ' . h($row['icon']) . '"></i></span>'
			: '<span class="pg-icon-tile pg-icon-tile-lg pg-tone-' . $group_icons[$group_key][1] . '" aria-hidden="true"><i class="bi bi-' . $group_icons[$group_key][0] . '"></i></span>';

		$inner = $tile . '
				<span class="connections-row-main">
					<span class="connections-row-name">' . h($row['name']) . '</span>
					<span class="pg-text-meta d-block">' . h($row['line']) . '</span>
					' . (($row['uses'] !== '') ? '<span class="pg-text-2 d-block">' . h($row['uses']) . '</span>' : '') . '
				</span>
				<span class="connections-row-side">' . connections_row_pill($row) . '
					<span class="pg-button pg-button-sm pg-button-quiet">' . h((($row['kind'] !== 'settings') && (pg_connections_screen_action($row['state']) === 'connect')) ? lang('Connect') : lang('Manage')) . '</span>
				</span>';

		$page_service = ($row['kind'] === 'provider') ? array_search($row['provider'], pg_connections_screen_page_providers(), true) : false;

		if (!empty($row['closed'])) {

			// Nothing can be connected here: no pill, no button, no link.
			$group_rows .= '
			<div class="pg-card-inner-row connections-row"' . $hidden . '>' . $tile . '
				<span class="connections-row-main">
					<span class="connections-row-name">' . h($row['name']) . '</span>
					<span class="pg-text-meta d-block">' . h($row['line']) . '</span>
					<span class="pg-text-2 d-block">' . h($row['uses']) . '</span>
					<span class="pg-text-meta d-block">' . h($row['closed']) . '</span>
				</span>
			</div>';

		} elseif (($page_service !== false) && (isset($rows[$page_service]) || (pg_connections_screen_provider_page($page_service, $rows) !== ''))) {

			// The provider's application is set up on its service's page.
			$group_rows .= '
			<a class="pg-card-inner-row connections-row" href="' . h(pg_connections_screen_row_url($page_service, $query, $filter)) . '"' . $hidden . '>'
				. $inner . '
			</a>';

		} elseif ($row['kind'] === 'provider') {

			$provider_key = $row['provider'];
			$provider_draft = (is_array($draft) && ($draft['provider'] === $provider_key)) ? $draft : null;

			$group_rows .= '
			<button type="button" class="pg-card-inner-row connections-row connections-open" data-drawer="connections-' . h($provider_key) . '" aria-haspopup="dialog"' . $hidden . '>'
				. $inner . '
			</button>';

			$drawers .= connections_provider_drawer($provider_key, $providers[$provider_key], $provider_apps[$provider_key],
				isset($site_accounts[$provider_key]) ? $site_accounts[$provider_key] : array(), $provider_draft, $can_seal, $redirect_uri);

		} elseif ($row['kind'] === 'settings') {

			// The folded mail routes open their Site Settings category.
			$group_rows .= '
			<a class="pg-card-inner-row connections-row" href="' . h($row['url']) . '"' . $hidden . '>'
				. $inner . '
			</a>';

		} elseif (connections_list_opens_card($id, $row, $registry, $user, $is_manager, $provider_apps, $ai_services)) {

			// The page would only show its state: the row opens the card.
			$group_rows .= '
			<a class="pg-card-inner-row connections-row" href="' . h($row['url']) . '"' . $hidden . '>'
				. $inner . '
			</a>';

		} else {

			// A service opens its own page.
			$group_rows .= '
			<a class="pg-card-inner-row connections-row" href="' . h(pg_connections_screen_row_url($id, $query, $filter)) . '"' . $hidden . '>'
				. $inner . '
			</a>';

		}

	}

	if ($fold_at < count($ids)) {
		$group_rows .= '
			<div class="pg-card-inner-row">
				<button type="button" class="pg-gather-toggle connections-more">'
					. h(lang(array('string' => 'Show all ({var:1} more)', 'vars' => pg_format_number(count($ids) - $fold_at, 0))))
					. ' <i class="bi bi-chevron-down" aria-hidden="true"></i></button>
			</div>';
	}

	$groups_html .= '
		<section class="mb-6" aria-labelledby="connections-group-' . h($group_key) . '">
			<h2 class="pg-group-label mb-2 ms-1" id="connections-group-' . h($group_key) . '">' . h($group_labels[$group_key]) . '<span class="pg-count">' . count($ids) . '</span></h2>
			<div class="pg-card-inner connections-list">' . $group_rows . '</div>
		</section>';

}

if ($groups_html === '') {
	$groups_html = '
		<div class="pg-card p-6 text-center">
			<p class="pg-title-status mb-2">' . h((pg_connections_screen_empty_cause($query, $counts) === 'no_match')
				? lang(array('string' => 'No service matches “{var:1}”.', 'vars' => $query))
				: lang('No service is in this state.')) . '</p>
			<p class="pg-text-2">' . h(lang('The search looks in the names, groups, uses and places of the services.')) . '</p>
			<a class="pg-button pg-button-sm pg-button-quiet" href="connections.php">' . h(lang('Clear search')) . '</a>
		</div>';
}

/* The other side: what connects to the site, counted as Application
   Access counts it, for a user who may open that screen. Nothing of it is
   copied here. */

$other_side = '';

if (isset($tool_labels['api_settings.php'])) {

	$other = pg_connections_screen_other_side();

	$other_side = '
		<div class="position-sticky" style="top:3.3rem;">
			<section class="pg-card p-5" id="connections-other-side" aria-labelledby="connections-other-side-title">
				<h2 class="pg-title-status mb-1" id="connections-other-side-title">' . h(lang('What connects to the site')) . '</h2>
				<p class="pg-card-sub mb-4">' . h(lang('Applications that connect to the site with a key, a device or OAuth are managed in Application Access.')) . '</p>
				<dl class="pg-kv mb-5">
					<dt>' . h(lang('Applications')) . '</dt><dd class="pg-tabular">' . pg_format_number($other['applications'], 0)
						. (($other['errors'] > 0) ? ' <span class="fg-danger">· ' . h(lang(array('string' => 'Errors in 24 hours: {var:1}', 'vars' => pg_format_number($other['errors'], 0)))) . '</span>' : '') . '</dd>
					<dt>' . h(lang('Devices')) . '</dt><dd class="pg-tabular">' . pg_format_number($other['devices'], 0) . '</dd>
					<dt>' . h(lang('Connected applications')) . '</dt><dd class="pg-tabular">' . pg_format_number($other['connected'], 0) . '</dd>
					<dt>' . h(lang('Webhook subscriptions')) . '</dt><dd class="pg-tabular">' . pg_format_number($other['webhooks'], 0) . '</dd>
				</dl>
				<a class="pg-button pg-button-quiet" href="api_settings.php">' . h(lang('Open Application Access')) . ' <i class="bi bi-arrow-right ms-1" aria-hidden="true"></i></a>
			</section>
		</div>';

}

/* The search and the state filter, both in the address. */

$filter_link = function ($value) use ($query) {
	$params = array_filter(array('q' => $query, 'state' => $value), 'strlen');
	return 'connections.php' . ($params ? '?' . http_build_query($params) : '');
};

$segments = '';

foreach (array('' => lang('All'), 'attention' => lang('Needs attention'), 'connected' => lang('Connected'), 'not_connected' => lang('Not connected')) as $value => $label) {
	$segments .= '<a class="pg-seg-item' . (($filter === $value) ? ' is-active" aria-current="true' : '') . '" href="' . h($filter_link($value)) . '">'
		. h($label) . '<span class="pg-seg-count pg-tabular">' . (int) $counts[($value === '') ? 'all' : $value] . '</span></a>';
}

$search_form = '
	<form method="get" action="connections.php" class="disable_shortcut" role="search">
		' . (($filter !== '') ? '<input type="hidden" name="state" value="' . h($filter) . '">' : '') . '
		<label class="form-control form-control-sm form-adorn rounded-pill pg-toolbar-search connections-search">
			<span class="form-adorn-text" aria-hidden="true"><i class="bi bi-search"></i></span>
			<input type="search" class="form-ghost" name="q" value="' . h($query) . '" maxlength="100"
				placeholder="' . h(lang('Search for a service, group or use')) . '" aria-label="' . h(lang('Search for a service, group or use')) . '">
		</label>
	</form>';

/* ---------------------------------------------------------------------------
   The screen
   --------------------------------------------------------------------------- */

// A ready-made MCP connector's page: back from the service's sign-in (its
// message, and the server's tools read), and what a refused form or Add
// kept, both read before the messages are printed and the form emptied.
$mcp_kept = null;

if (($page_id !== '') && (pg_connections_screen_mcp_connector($page_id) !== '') && connections_mcp_may_manage($user)) {

	$mcp_viewer = connections_workspace_viewer($user);

	if (isset($_GET['mcp_connected'])) {
		ws_mcp_settings_returned($mcp_viewer, $liveform);
	}

	$mcp_kept = ws_mcp_settings_kept($liveform);

}

// How the write or the sign-in that brought the person back here ended,
// for the return to the card that led here: a Save that went through
// (saved=), or a Connect (connect.php's message, an MCP connector's
// sign-in). A refusal, a warning to be read, or a Paraşüt company that
// could not be read, stays.
$back_done = '';

if (is_array($back) && !$liveform->check_form_errors() && !$liveform->get_warning_messages()) {

	if (!empty($_GET['saved'])) {
		$back_done = 'saved';
	}

	if ((is_array($flash) && ($flash['kind'] === 'notice') && empty($parasut_answer['warnings']) && empty($books_connected['warnings'])) || isset($_GET['mcp_connected'])) {
		$back_done = 'connected';
	}

}

$liveform_messages = $liveform->get_messages();

$messages = '
	<div class="row"><div class="col-12">
		' . $liveform_messages . '
		' . ($can_seal
			? ''
			: '<div class="alert theme-danger">' . h(lang('This site has no encryption key, so it cannot keep the permissions of a connected account.')) . '</div>') . '
	</div></div>';

$provider_page = ($page_id !== '') ? pg_connections_screen_provider_page($page_id, $rows) : '';

if ($provider_page !== '') {

	// An account provider's own page: its application and its accounts.
	$page_row = $rows['provider_' . $provider_page];
	$provider = $providers[$provider_page];

	$shell = pg_page_shell(array(
		'title'               => $page_row['name'] . ' - ' . lang('Connections'),
		'extra classes'       => 'pg-measure-edit',
		'icon'                => 'settings',
		'heading'             => $page_row['name'],
		'heading_description' => $group_labels['providers'] . (($page_row['uses'] !== '') ? ' · ' . $page_row['uses'] : ''),
		'breadcrumb'          => array(
			array('label' => lang('System tools'), 'url' => OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/system_tools.php'),
			array('label' => lang('Connections'), 'url' => OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/' . pg_connections_screen_list_url($query, $filter, 'providers')),
			array('label' => $page_row['name']),
		),
		'back'                => $back_shell,
	));

	$details = '';
	$page_cards = pg_connections_screen_page_cards($page_id, array(
		'manager'   => $is_manager,
		'signin'    => connections_signin_may_manage($user),
		'mailboxes' => connections_mailboxes_may_manage($user),
	));

	// Connect an account for mailboxes, back to where the person came from.
	$mail_part = '';

	if (in_array('mailboxes', $page_cards, true) && pg_connect_purpose('mail_read')) {
		$mail_part = connections_mail_part($provider_page,
			isset($site_accounts[$provider_page]) ? $site_accounts[$provider_page] : array(),
			pg_connect_app_ready($provider_apps[$provider_page]) && $can_seal,
			pg_connect_return_path(pg_connections_back_page_url($page_id, $back)));
	}

	// Google's two applications are shown together: the connected accounts'
	// one falls back to the Sign in with Google application. Microsoft's one
	// application serves both, so its part only leads to the switch.
	$signin_part = '';

	if (in_array('signin', $page_cards, true)) {
		$signin_part = ($provider_page === 'google')
			? connections_signin_google_part()
			: connections_signin_microsoft_part(pg_connect_app_ready($provider_apps[$provider_page]));
	}

	if (in_array('details', $page_cards, true)) {

		$hint = connections_app_hint($provider_apps[$provider_page]);

		$details = '
		<section class="pg-card p-5 mb-6" id="connections-details" aria-labelledby="connections-page-details">
			<h2 class="pg-title-section mb-1" id="connections-page-details">' . h(lang('Connection details')) . '</h2>
			<p class="pg-card-sub mb-4">' . h((($signin_part !== '') && ($provider_page === 'google'))
				? lang('The Google applications the site signs people in and connects its accounts through.')
				: lang(array('string' => 'The {var:1} application the site connects its accounts through.', 'vars' => $provider['label']))) . '</p>
			' . $signin_part . '
			' . (($signin_part !== '') ? '<h3 class="pg-group-label mt-5 mb-1">' . h(($provider_page === 'google') ? lang('Connected accounts application') : lang('Application')) . '</h3>' : '') . '
			' . (($hint === '') ? '' : '<p class="pg-field-help mt-0">' . h($hint) . '</p>') . '
			' . connections_app_form($provider_page, $provider, $provider_apps[$provider_page],
				(is_array($draft) && ($draft['provider'] === $provider_page)) ? $draft : null, $can_seal, $redirect_uri, $page_id) . '
			' . (($provider_page === 'google') ? connections_google_cloud_parts($registry, $rows) : '') . '
		</section>';

	} elseif ($signin_part !== '') {

		$details = '
		<section class="pg-card p-5 mb-6" id="connections-details" aria-labelledby="connections-page-details">
			<h2 class="pg-title-section mb-4" id="connections-page-details">' . h(lang('Connection details')) . '</h2>
			' . $signin_part . '
		</section>';

	}

	$main = $messages . '
	<div class="row g-5">
		<div class="col-12 lg:col-8 2xl:col-9">
			' . connections_provider_page($provider_page, $provider, $page_row, $provider_apps[$provider_page],
				isset($site_accounts[$provider_page]) ? $site_accounts[$provider_page] : array(),
				pg_connections_screen_provider_uses($provider_page, $registry, $rows), $rows, $registry, $details, $can_seal, $mail_part) . '
		</div>
	</div>';

	$drawers = '';
	$connect_return = pg_connections_back_page_url($page_id, $back);

	// What returning to the card asks of this page: its application set up.
	// Mailboxes is the exception: its account is connected here, so only a
	// Connect returns there.
	$back_state = (pg_connect_app_ready($provider_apps[$provider_page]) && !(is_array($back) && ($back['card'] === 'pgset-ws-mail')))
		? 'connected' : 'not_connected';

} elseif ($page_id !== '') {

	$page_row = $rows[$page_id];
	$page_group = $page_row['group'];

	$shell = pg_page_shell(array(
		'title'               => $page_row['name'] . ' - ' . lang('Connections'),
		'extra classes'       => 'pg-measure-edit',
		'icon'                => 'settings',
		'heading'             => $page_row['name'],
		'heading_description' => $group_labels[$page_group] . ' · ' . $page_row['uses'],
		'breadcrumb'          => array(
			array('label' => lang('System tools'), 'url' => OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/system_tools.php'),
			array('label' => lang('Connections'), 'url' => OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/' . pg_connections_screen_list_url($query, $filter, $page_group)),
			array('label' => $page_row['name']),
		),
		'back'                => $back_shell,
	));

	$page_providers = pg_connections_screen_page_providers();
	$page_provider = isset($page_providers[$page_id]) ? $page_providers[$page_id] : '';
	$ws_viewer = ($page_id === 'github') ? connections_workspace_viewer($user) : null;

	// A Google or Microsoft account service asks for the provider's
	// application on its own page while it is missing.
	$apps_ready = array();

	foreach ($provider_apps as $app_provider => $app) {
		$apps_ready[$app_provider] = pg_connect_app_ready($app);
	}

	$app_provider = isset($registry[$page_id]) ? pg_connections_screen_app_here($page_id, $registry[$page_id], $apps_ready, $is_manager) : '';
	$app_provider = isset($providers[$app_provider]) ? $app_provider : '';

	$page = array(
		'cards'   => pg_connections_screen_page_cards($page_id, connections_page_can($page_id, $user, $is_manager, $app_provider, $ws_viewer)),
		'app'          => '',
		'details'      => '',
		'note'         => '',
		'own'          => '',
		'uses'         => '',
		'status_extra' => '',
		'here'         => pg_connections_screen_page_here($page_id, array_merge(array_keys($ai_services), pg_ad_conversion_services())),
	);

	// A card gateway's page: its keys and the card that chooses it.
	if (in_array($page_id, pg_connections_screen_gateway_pages(), true)) {
		$page = connections_gateway_page($page, $page_id, connections_commerce_may_manage($user));
	}

	// Stripe's, PayPal's and PayTR's pages: their keys and the card that
	// chooses or switches them on.
	if (in_array($page_id, pg_connections_screen_driver_pages(), true)) {
		$page = connections_driver_page($page, $page_id, connections_commerce_may_manage($user));
	}

	// PayPal Express Checkout's keys below PayPal Checkout's, and Givex's page.
	if (pg_payment_method_connection_for_page($page_id) !== '') {
		$page = connections_method_page($page, pg_payment_method_connection_for_page($page_id), connections_commerce_may_manage($user));
	}

	// Keys saved while nothing takes payments with them: what to do next,
	// for who may open the card it is done on.
	if (in_array($page_id, pg_connections_screen_commerce_pages(), true) && connections_commerce_may_manage($user)) {
		$page['status_extra'] = connections_payment_status_next($page_id) . $page['status_extra'];
	}

	// A carrier label service's page: its keys and the Shipping card that
	// switches it on.
	if (in_array($page_id, pg_connections_screen_label_pages(), true) && (pg_label_driver($page_id) !== null)) {
		$page = connections_label_page($page, $page_id, connections_commerce_may_manage($user));
	}

	// UPS's, FedEx's and USPS's pages: the application and the Shipping card
	// that puts it to use.
	if (in_array($page_id, pg_connections_screen_carrier_pages(), true)) {
		$page = connections_carrier_page($page, $page_id, connections_commerce_may_manage($user));
	}

	// An address autocomplete provider's page: its key or server and the card
	// that switches it on.
	if (in_array($page_id, pg_connections_screen_address_pages(), true) && (pg_addr_provider_definition($page_id) !== null)) {
		$page = connections_addr_page($page, $page_id, connections_commerce_may_manage($user));
	}

	// Google Merchant Center's page: the account, the feed and its issues.
	if ($page_id === 'merchant_center') {
		$page = connections_merchant_page($page, connections_commerce_may_manage($user));
	}

	// An e-document provider's page: its connection and the card that picks
	// it.
	if (in_array($page_id, pg_connections_screen_accounting_pages(), true)) {
		$page = connections_edoc_page($page, $page_id, connections_accounting_may_manage($user), $draft, $can_seal, $redirect_uri);
	}

	// Xero's page: its application, organisation and accounts. Its
	// application is no row of Account providers (listed => false), so the
	// Status card's Connect is made ready from here.
	if (($page_id === 'xero') && isset($providers['xero'])) {
		require_once(PG_FUNCTIONS_DIR . '/includes/fn/xero_page.php');
		$provider_apps['xero'] = pg_connect_app('xero');
		$xero_hint = connections_app_hint($provider_apps['xero']);
		$xero_form = (($xero_hint === '') ? '' : '<p class="pg-field-help mt-0">' . h($xero_hint) . '</p>')
			. connections_app_form('xero', $providers['xero'], $provider_apps['xero'],
				(is_array($draft) && ($draft['provider'] === 'xero')) ? $draft : null, $can_seal, $redirect_uri, 'xero');
		$page = connections_drawn(function () use ($page, $user, $xero_form) {
			return pg_xero_page($page, connections_accounting_may_manage($user), $xero_form);
		});
	}

	// QuickBooks' page: its application, environment, company, accounts and
	// tax codes; as Xero's, its application is set up here.
	if (($page_id === 'quickbooks') && isset($providers['quickbooks'])) {
		require_once(PG_FUNCTIONS_DIR . '/includes/fn/quickbooks_page.php');
		$provider_apps['quickbooks'] = pg_connect_app('quickbooks');
		$quickbooks_hint = connections_app_hint($provider_apps['quickbooks']);
		$quickbooks_form = (($quickbooks_hint === '') ? '' : '<p class="pg-field-help mt-0">' . h($quickbooks_hint) . '</p>')
			. connections_app_form('quickbooks', $providers['quickbooks'], $provider_apps['quickbooks'],
				(is_array($draft) && ($draft['provider'] === 'quickbooks')) ? $draft : null, $can_seal, $redirect_uri, 'quickbooks');
		$page = connections_drawn(function () use ($page, $user, $quickbooks_form) {
			return pg_quickbooks_page($page, connections_accounting_may_manage($user), $quickbooks_form);
		});
	}

	// Google reviews' page: its key and Place ID, and what reads them.
	if ($page_id === 'google_reviews') {
		$page = connections_grev_page($page, connections_integrations_may_manage($user), $can_seal);
	}

	// Claude's page: the routine's address and token, and the row that uses
	// them.
	if ($page_id === 'claude') {
		$page = connections_claude_page($page, connections_claude_may_manage($user));
	}

	// A ready-made MCP connector's page: its server's address and sign-in,
	// and the row whose tools use it.
	if (pg_connections_screen_mcp_connector($page_id) !== '') {
		$page = connections_mcp_page($page, $page_id, connections_mcp_may_manage($user), $mcp_kept);
	}

	// Slack's, Teams' and Telegram's pages: their targets and the cards
	// that send to them.
	if (in_array($page_id, array('slack', 'teams', 'telegram'), true)) {
		$page = connections_notify_page($page, $page_id, connections_chat_notify_may_manage($user));
	}

	// A CAPTCHA provider's page: its keys and the card that chooses it.
	if (in_array($page_id, array('turnstile', 'hcaptcha'), true)) {
		$page = connections_captcha_page($page, $page_id, connections_signin_may_manage($user), $can_seal);
	}

	// Sign in with Apple's page: its application and the switch that uses it.
	if ($page_id === 'signin_apple') {
		$page = connections_signin_apple_page($page, connections_signin_may_manage($user), $can_seal);
	}

	// An SMS provider's page: its account and the SMS cards that use it.
	if (in_array($page_id, array('netgsm', 'iletimerkezi', 'twilio'), true)) {
		$page = connections_sms_page($page, $page_id, connections_contact_may_manage($user), $liveform);
	}

	// Mailchimp's page: its key, list and sync, and the row that shows it.
	if ($page_id === 'mailchimp') {
		$page = connections_mailchimp_page($page, connections_mail_sending_may_manage($user));
	}

	// WhatsApp's and İYS's pages: the account and the cards that use it.
	if (in_array($page_id, array('whatsapp', 'iys'), true)) {
		$page = connections_contact_page($page, $page_id, connections_contact_may_manage($user));
	}

	// Figma's page: the personal access token and the start that reads with it.
	if ($page_id === 'figma') {
		$page = connections_figma_page($page, $is_manager, $can_seal, $liveform);
	}

	// Unsplash's page: the access key and the image editor that searches with it.
	if ($page_id === 'unsplash') {
		$page = connections_unsplash_page($page, $is_manager, $liveform);
	}

	// 3D drawings' page: their state, today's numbers and the site's switch.
	if ($page_id === 'drawing_3d') {
		$page = pg_drawing_3d_page($page, pg_drawing_3d_page_places_for($user, isset($tool_labels['api_settings.php'])));
	}

	// Cloudflare's page: the token, its zone and Cloudflare Tools.
	if ($page_id === 'cloudflare') {
		$page = connections_cloudflare_page($page, connections_page_can($page_id, $user, $is_manager, '', null)['cloudflare'], $liveform);
	}

	// Google Cloud Translation's page: its key and the languages that use it.
	if ($page_id === 'google_translate') {
		$page = connections_translate_page($page, connections_languages_may_manage($user), $can_seal);
	}

	// Google Analytics' page: its tag, its figures and where both are used.
	if ($page_id === 'google_analytics') {
		$page = connections_ga_page($page, connections_privacy_may_manage($user));
	}

	// IndexNow's page: its key and the SEO card that shows it.
	if ($page_id === 'indexnow') {
		$page = connections_indexnow_page($page, connections_seo_may_manage($user));
	}

	// Meta Conversions API's page: its pixel and token, the events it gets
	// and the consent boxes, under the Visitors and privacy gate.
	if ($page_id === 'meta_capi') {
		$page = pg_ad_conversion_meta_page($page, connections_privacy_may_manage($user), $can_seal);
	}

	// TikTok Events API's page: its pixel code and token, the events it gets
	// and the consent boxes, under the Visitors and privacy gate.
	if ($page_id === 'tiktok_events') {
		$page = pg_ad_conversion_tiktok_page($page, connections_privacy_may_manage($user), $can_seal);
	}

	// GA4 Measurement Protocol's page: its API secret beside the Google
	// Analytics page's Measurement ID, the events it gets and the consent
	// boxes, under the Visitors and privacy gate.
	if ($page_id === 'ga4_mp') {
		$page = pg_ad_conversion_ga4_page($page, connections_privacy_may_manage($user), $can_seal);
	}

	// An ad service's events: the daily counts and the last 50, below its
	// details, under the same gate.
	if (in_array($page_id, pg_ad_conversion_services(), true) && connections_privacy_may_manage($user)) {
		$page['details'] .= pg_ad_conversion_log_card($page_id);
	}

	// Xero's or QuickBooks' sends: the daily counts, the last 50 and Try
	// again, below its details, under the gate of Site Settings › Accounting.
	if (in_array($page_id, array('xero', 'quickbooks'), true) && isset($providers[$page_id]) && connections_accounting_may_manage($user)) {
		require_once(PG_FUNCTIONS_DIR . '/includes/fn/accounting_sync_log.php');
		$page['details'] .= pg_accounting_sync_log_card(true, $page_id);
	}

	// Google Drive's, OneDrive's and Dropbox's pages: connect an account for
	// backups, back to the card that led here (the Backups card).
	if (in_array('backups', $page['cards'], true)) {
		$backup_type = pg_backup_cloud_type_of_service($page_id);
		$backup_provider = pg_backup_cloud_types()[$backup_type]['provider'];
		$page['status_extra'] .= connections_backup_part($backup_provider,
			isset($providers[$backup_provider]) ? $providers[$backup_provider]['label'] : $backup_provider,
			isset($provider_apps[$backup_provider]) && pg_connect_app_ready($provider_apps[$backup_provider]) && $can_seal && pg_connect_purpose('backup'),
			pg_connect_return_path(pg_connections_back_page_url($page_id, $back)));
	}

	// An AI provider's page: its key, and the assistants that use it.
	if (isset($ai_services[$page_id])) {
		$page = connections_ai_page($page, $page_id, $page_row['name'], $ai_services[$page_id], connections_ai_may_manage($user), $can_seal);
	}

	if (in_array('details', $page['cards'], true) && isset($providers[$page_provider])) {

		$hint = connections_app_hint($provider_apps[$page_provider]);

		$page['details'] = '
		<section class="pg-card p-5 mb-6" id="connections-details" aria-labelledby="connections-page-details">
			<h2 class="pg-title-section mb-1" id="connections-page-details">' . h(lang('Connection details')) . '</h2>
			<p class="pg-card-sub mb-4">' . h(lang(array('string' => 'The {var:1} application the site connects its accounts through.', 'vars' => $providers[$page_provider]['label']))) . '</p>
			' . (($hint === '') ? '' : '<p class="pg-field-help mt-0">' . h($hint) . '</p>') . '
			' . connections_app_form($page_provider, $providers[$page_provider], $provider_apps[$page_provider],
				(is_array($draft) && ($draft['provider'] === $page_provider)) ? $draft : null, $can_seal, $redirect_uri, $page_id) . '
		</section>';

	}

	if (in_array('app', $page['cards'], true)) {
		$page['app'] = connections_app_card($page_id, $app_provider, $providers[$app_provider],
			isset($provider_apps[$app_provider]) ? $provider_apps[$app_provider] : null,
			(is_array($draft) && ($draft['provider'] === $app_provider)) ? $draft : null, $can_seal, $redirect_uri);
	}

	if (in_array('repositories', $page['cards'], true)) {
		require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
		require_once(PG_FUNCTIONS_DIR . '/includes/workspace/github_links.php');
		$page['own'] = ws_github_links_page_card(pg_connections_screen_page_url($page_id), $ws_viewer);
	}

	// The GitHub MCP connector is a connection of its own, with its own
	// token: the account connected here only manages repository webhooks.
	if ($page_id === 'github') {
		$page['note'] = '
			<p class="pg-text-meta mt-4 mb-0">' . h(lang('The GitHub MCP connector of the Workspace\'s assistants is a connection of its own, with its own token.')) . '
				' . (isset($rows['mcp_github'])
					? '<a href="' . h(pg_connections_screen_page_url('mcp_github')) . '">' . h(lang('GitHub MCP connector')) . '</a>'
					: '') . '</p>';
	}

	$main = $messages . '
	<div class="row g-5">
		<div class="col-12 lg:col-8 2xl:col-9">
			' . connections_service_page($page_id, $registry[$page_id], $page_row,
				'<span class="pg-icon-tile pg-icon-tile-lg pg-tone-' . $group_icons[$page_group][1] . '" aria-hidden="true"><i class="bi bi-' . $group_icons[$page_group][0] . '"></i></span>',
				$facts, $providers, $provider_apps, $can_seal, $page) . '
		</div>
	</div>';

	$drawers = '';
	$connect_return = pg_connections_back_page_url($page_id, $back);
	$back_state = $page_row['state'];

} else {

	// No save bar: each provider saves its own application through its own form.
	$shell = pg_page_shell(array(
		'title'               => lang('Connections'),
		'extra classes'       => 'pg-measure-edit',
		'icon'                => 'settings',
		'heading'             => lang('Connections'),
		'heading_description' => lang('The outside services the site works with: what is connected, what stopped, and the one place of each one\'s settings.'),
		'breadcrumb'          => array(
			array('label' => lang('System tools'), 'url' => OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/system_tools.php'),
			array('label' => lang('Connections')),
		),
	));

	$main = pg_screen_toolbar(array(
			'grow' => '<div class="connections-find">' . $search_form
				. '<div class="pg-seg pg-list-seg" role="group" aria-label="' . h(lang('Filter by state')) . '">' . $segments . '</div></div>',
		), array('label' => lang('Connections'))) . '
		' . (($counts['none'] > 0)
			? '<p class="pg-text-meta mb-5">' . h(lang(array('string' => '{var:1} services whose state cannot be read are listed only under All.', 'vars' => pg_format_number($counts['none'], 0)))) . '</p>'
			: '') . '

		' . $messages . '

		<div class="row g-5">
			<div class="col-12 lg:col-8 2xl:col-9 order-1">
				' . ((($attention_rows !== '') && ($query === '') && ($filter !== 'connected') && ($filter !== 'not_connected'))
					? '<section class="pg-card connections-attention p-5 mb-6" aria-labelledby="connections-attention-title">
						<h2 class="pg-title-section mb-1" id="connections-attention-title">' . h(lang('Needs attention')) . '</h2>
						<p class="pg-card-sub mb-4">' . h(lang('These connections stopped working; the features that use them wait until they are connected again.')) . '</p>
						<div class="pg-card-inner">' . $attention_rows . '</div>
					</section>'
					: '') . '
				' . $groups_html . '
			</div>
			<div class="col-12 lg:col-4 2xl:col-3 order-2">' . $other_side . '</div>
		</div>';

	$connect_return = 'connections.php';
	$back_state = '';

}

// Cleared only now: a service page's fields have read what a refused write
// kept and marked (the SMS providers' account, Figma's token).
$liveform->remove_form();

// A Save or a Connect that completes the service returns to the card that
// led here, with a line saying what was connected (read by the card's
// screen, includes/settings/screen.php). connect.php's own message is put
// back for the cards that read it (Mailboxes, Backups).
if (($page_id !== '') && pg_connections_back_due($back, $back_done, $back_state)) {

	$back_url = pg_connections_back_destination($back, $page_id);

	if ($back_url === '') {
		$back_url = pg_settings_link($back['category'], $back['card']);
	}

	$back_text = '';

	if (($back_done === 'connected') && is_array($flash)) {
		pg_connect_flash($flash['kind'], $flash['text'], $flash['connection_id']);
	} elseif ($provider_page !== '') {
		$back_text = lang(array('string' => 'The {var:1} application is set up.', 'vars' => $providers[$provider_page]['label']));
	} else {
		$back_text = lang(array('string' => '{var:1} is connected.', 'vars' => $rows[$page_id]['name']));
	}

	$_SESSION['software']['settings_returned'] = array('category' => $back['category'], 'text' => $back_text);

	header('Location: ' . URL_SCHEME . HOSTNAME_SETTING . PATH . SOFTWARE_DIRECTORY . '/' . $back_url);
	exit();

}

// The drawer addresses of the providers whose application is on a page.
$moved_drawers = array();

foreach (pg_connections_screen_page_providers() as $moved_page => $moved_provider) {
	if (isset($rows['provider_' . $moved_provider]) && (isset($rows[$moved_page]) || (pg_connections_screen_provider_page($moved_page, $rows) !== ''))) {
		$moved_drawers['connections-' . $moved_provider] = pg_connections_screen_page_url($moved_page);
	}
}

echo $shell . '

<main id="content" class="container-fluid">
	' . $main . '

	' . $drawers . '

	<form method="post" action="connections.php" id="connections_form" class="disable_shortcut d-none">
		' . get_token_field() . '
		<input type="hidden" name="connections_action" value="" id="connections_action">
		<input type="hidden" name="connection_id" value="" id="connections_id">
		' . (($page_id !== '') ? '<input type="hidden" name="connections_return" value="' . h($page_id) . '">' : '') . '
	</form>

	<form method="post" action="connect.php" id="connections_connect_form" class="disable_shortcut d-none" data-return="' . h(pg_connect_return_path($connect_return)) . '">
		' . pg_connect_start_fields('', 'account', $connect_return) . '
	</form>
</main>

<script>
(function () {

	var phone = window.matchMedia("(max-width: 575.98px)");

	// A page led to from a Site Settings card: each of its forms carries the
	// card, so a Save keeps the way back and can return there.
	var from = ' . json_encode(is_array($back) ? $back['value'] : '', JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) . ';
	if (from) {
		document.querySelectorAll("form").forEach(function (form) {
			var action = form.getAttribute("action") || "";
			if (String(form.method).toLowerCase() !== "post" || (action !== "" && !/(^|\/)connections\.php(\?|#|$)/.test(action)) || form.elements.connections_from) { return; }
			var field = document.createElement("input");
			field.type = "hidden";
			field.name = "connections_from";
			field.value = from;
			form.appendChild(field);
		});
	}

	// A provider row opens its drawer; on a phone the drawer is a sheet
	// from the bottom.
	var openDrawer = function (id) {
		var drawer = document.getElementById(id);
		if (!drawer || !window.pgUI) { return false; }
		drawer.classList.toggle("drawer-end", !phone.matches);
		drawer.classList.toggle("drawer-bottom", phone.matches);
		pgUI.drawer.show(drawer);
		return true;
	};

	// What the page\'s notice says of a save or a connect lies behind the
	// drawer that opens with it: the drawer says it too, under the field at
	// fault, else at the top of its body.
	var tellInside = function (drawer) {
		var said = [].slice.call(document.querySelectorAll(".software_error, .software_notice, .software_warning")).filter(function (box) {
			return !box.closest("dialog");
		});
		var field = drawer.querySelector(".is-invalid[aria-invalid=\'true\']");
		var reason = said.length ? said[0].querySelector(".error") : null;
		if (!said.length) { return; }
		if (field && reason && window.pgFieldInvalid) {
			window.pgFieldInvalid(field, true, reason.textContent.trim());
			field.focus({ preventScroll: true });
			field.scrollIntoView({ block: "center" });
			return;
		}
		var body = drawer.querySelector(".drawer-body");
		body.prepend.apply(body, said.map(function (box) {
			var copy = box.cloneNode(true);
			copy.classList.add("connections-drawer-said");
			return copy;
		}));
	};

	// The drawer a refused save, an address (#connections-dropbox) or the
	// return from a provider names opens with the screen; a provider whose
	// application moved onto its page (#connections-google) goes there.
	var pages = ' . json_encode($moved_drawers, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) . ';
	var openNamed = function (event) {
		var first = !event;
		var named = window.location.hash.match(/^#(connections-[a-z0-9_]+)$/);
		if (named && pages[named[1]]) {
			window.location.replace(pages[named[1]]);
			return;
		}
		document.querySelectorAll("dialog.connections-drawer").forEach(function (drawer) {
			if (drawer.dataset.open === "1" || (named && drawer.id === named[1])) {
				delete drawer.dataset.open;
				pgUI.ready(function () { if (openDrawer(drawer.id) && first) { tellInside(drawer); } });
			}
		});
	};

	if (window.pgUI) {
		openNamed();
		window.addEventListener("hashchange", openNamed);
	}

	// Caught before the panel\'s own link handlers, which would open the
	// Site Settings window behind the drawer.
	document.addEventListener("click", function (e) {
		var open = e.target.closest(".connections-open");
		if (open && openDrawer(open.dataset.drawer)) {
			e.preventDefault();
			e.stopPropagation();
		}
	}, true);

	// On a narrow screen the filter scrolls sideways: the chosen one is
	// brought into view.
	var chosen = document.querySelector(".connections-find .pg-seg-item.is-active");
	if (chosen) {
		var seg = chosen.parentNode;
		var past = chosen.getBoundingClientRect().right - seg.getBoundingClientRect().right;
		if (past > 0) {
			seg.scrollLeft += past + 8;
		}
	}

	// Buttons post through forms outside the panels, so that no panel holds
	// a form inside another and each destructive one asks first.
	document.addEventListener("click", function (e) {


		var more = e.target.closest(".connections-more");

		if (more) {
			var list = more.closest(".connections-list");
			list.querySelectorAll(":scope > [hidden]").forEach(function (row) { row.hidden = false; });
			more.parentNode.remove();
			return;
		}

		var action = e.target.closest(".connections-action");

		if (action) {
			if (action.dataset.confirm && !window.confirm(action.dataset.confirm)) { return; }
			document.getElementById("connections_action").value = action.dataset.action;
			document.getElementById("connections_id").value = action.dataset.id;
			document.getElementById("connections_form").submit();
			return;
		}

		var connect = e.target.closest(".connections-connect");

		if (connect) {
			var form = document.getElementById("connections_connect_form");
			form.elements.provider.value = connect.dataset.provider;
			form.elements.purpose.value = connect.dataset.purpose || "account";
			form.elements.connection_id.value = connect.dataset.connection;
			// Connect an account for mailboxes may return to Site Settings.
			form.elements["return"].value = connect.dataset["return"] || form.dataset["return"];
			form.submit();
			return;
		}

		var copy = e.target.closest(".connections-copy");

		if (copy) {
			// The button keeps its label; only the icon changes and the
			// visible status under the field says whether the copy happened.
			var field = document.getElementById(copy.dataset.target);
			var status = copy.parentNode.nextElementSibling;
			var icon = copy.querySelector("i");
			var done = function () {
				icon.className = "bi bi-check2 me-1";
				status.textContent = status.getAttribute("data-copied");
				setTimeout(function () {
					icon.className = "bi bi-clipboard me-1";
					status.textContent = "";
				}, 1500);
			};
			// Plain http has no clipboard API and a write can be refused:
			// copy the selected text the old way; when that fails too, leave
			// it selected and say so.
			var fallback = function () {
				var copied = false;
				field.focus();
				field.select();
				try { copied = document.execCommand("copy"); } catch (error) {}
				if (copied) {
					done();
				} else {
					icon.className = "bi bi-exclamation-triangle me-1";
					status.textContent = status.getAttribute("data-refused");
				}
			};
			if (navigator.clipboard && window.isSecureContext) {
				navigator.clipboard.writeText(field.value).then(done, fallback);
			} else {
				fallback();
			}
		}

	});

})();
</script>' . output_footer();
