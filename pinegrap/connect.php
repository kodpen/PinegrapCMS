<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Connecting an outside account (includes/fn/connect.php).
 *
 * POST: a panel screen starts a connection (provider, purpose, owner, the
 * screen to come back to); the browser is sent to the provider. A provider
 * connected from a pasted refresh token (pg_connect_paste()) is connected
 * here at once.
 *
 * GET: the provider sends the browser back here with a code, which is traded
 * for tokens; the browser then returns to the screen it came from with a
 * message. This address is the redirect address registered in every
 * provider's console (pg_connect_redirect_uri()).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

include('init.php');

if (pg_post_body_discarded()) {
	output_error(lang('The request was too large for this server and arrived empty.'), 413);
}

$user = validate_user();

// A provider built at run time is known once its feature has registered its
// builder: a Workspace MCP server's sign-in (mcp_<server id>).
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/mcp.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/connections_screen.php');

if (!pg_connect_schema_ready()) {
	output_error(lang('The database has not been upgraded yet. Run the software update first.'));
}

$back = function ($return) {
	header('Location: ' . URL_SCHEME . HOSTNAME_SETTING . PATH . SOFTWARE_DIRECTORY . '/' . pg_connect_return_path($return));
	exit();
};

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

	validate_token_field();

	$owner = (isset($_POST['owner']) && ($_POST['owner'] === 'person')) ? 'person' : 'site';

	// The site's own accounts serve every feature, so connecting one is the
	// same right as Application Access; a person's own account is theirs.
	if ($owner === 'site') {
		validate_area_access($user, 'manager');
	}

	$return = isset($_POST['return']) ? (string) $_POST['return'] : '';

	// A provider built at run time (an MCP server's) is connected from its
	// feature's own screen, under that screen's rules (the Workspace's: an
	// administrator), never through this form.
	$requested = pg_connect_provider(isset($_POST['provider']) ? (string) $_POST['provider'] : '');

	// A marketplace's account is connected under the gate of System tools ›
	// Marketplaces, an accounting service's under that of Site Settings ›
	// Accounting, wherever the form came from.
	pg_connections_provider_gate(isset($_POST['provider']) ? (string) $_POST['provider'] : '', $user);

	if (is_array($requested) && !empty($requested['built'])) {
		pg_connect_flash('error', lang('This kind of connection is not available.'));
		$back($return);
	}

	// A private application's account is connected from the refresh token
	// its owner copied from the provider's console (Amazon): it is tried at
	// once and the browser goes straight back.
	if (pg_connect_pasted($requested) && isset($_POST['refresh_token']) && is_string($_POST['refresh_token'])) {
		$pasted = pg_connect_paste(
			(string) $_POST['provider'],
			isset($_POST['purpose']) ? (string) $_POST['purpose'] : '',
			$owner,
			$user,
			(string) $_POST['refresh_token']);

		if ($pasted['ok']) {
			pg_connect_flash('notice', lang(array('string' => '{var:1} is connected.', 'vars' => $pasted['label'])), $pasted['connection_id']);
		} else {
			pg_connect_flash('error', $pasted['error']);
		}

		$back($return);
	}

	$start = pg_connect_start(
		isset($_POST['provider']) ? (string) $_POST['provider'] : '',
		isset($_POST['purpose']) ? (string) $_POST['purpose'] : '',
		$owner,
		$user,
		$return,
		isset($_POST['connection_id']) ? (int) $_POST['connection_id'] : 0);

	if (!$start['ok']) {
		pg_connect_flash('error', $start['error']);
		$back($return);
	}

	header('Location: ' . $start['url']);
	exit();

}

// The address called back after connecting keeps the same gate: the
// provider is the one the pending connection was started for.
$callback_state = (isset($_GET['state']) && is_string($_GET['state'])) ? $_GET['state'] : '';

if (($callback_state !== '') && isset($_SESSION['software']['connect'][$callback_state]['provider'])) {
	pg_connections_provider_gate((string) $_SESSION['software']['connect'][$callback_state]['provider'], $user);
}

$result = pg_connect_finish($_GET, $user);

if ($result['ok']) {
	pg_connect_flash('notice', lang(array('string' => '{var:1} is connected.', 'vars' => $result['label'])), $result['connection_id'], $result['params']);
} else {
	pg_connect_flash('error', $result['error']);
}

$back($result['return']);
