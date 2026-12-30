<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for New application's window in Application Access
 * (includes/api/app_new_view.php, assets/js/api_app_new.js) and its third
 * step, Connect (includes/api/app_drawer_view.php): a window with the look's
 * Step line, the one token before the key and the secret, what a starting
 * point without a secret shows, the tick that frees Close, what Create posts
 * and what a refused Create hands back, and that the token reaches no
 * address, storage or history.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/source_reader.php');

if (!defined('PG_API_PANEL')) {
	define('PG_API_PANEL', true);
}

if (!function_exists('lang')) {
	function lang($text) { return is_array($text) ? (string) $text['string'] : (string) $text; }
}

if (!function_exists('h')) {
	function h($text) { return htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8'); }
}

if (!function_exists('get_token_field')) {
	function get_token_field() { return '<input type="hidden" name="token" value="t">'; }
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/api_app_reach.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/app_access.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/app_templates.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/app_guides.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/app_drawer_view.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/app_new_view.php');

function api_app_new_window_test_source($file)
{
	return (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);
}

function api_app_new_window_test_cards()
{
	return api_app_templates(array(), array(), array(), null, true);
}

// Step 3 of a shop outside Turkey, for a starting point or a new secret.
function api_app_new_window_test_step($start, $made = array())
{
	$cards = api_app_new_window_test_cards();
	$kind = isset($cards[$start]) ? $cards[$start]['kind'] : 'server';
	$secret = ($kind === 'server') ? 'sk_live_topsecret' : '';

	return api_app_connect_step(array_merge(array(
		'name'       => 'Berlin stock sync',
		'key'        => 'pg_live_abc123',
		'secret'     => $secret,
		'kind'       => $kind,
		'start'      => $start,
		'automation' => ($start === 'automation'),
		'token'      => ($secret !== '') ? 'pgkt_pg_live_abc123.sk_live_topsecret' : ''
	), $made), 'https://shop.example.de', api_app_guides(array(
		'site'        => 'https://shop.example.de',
		'api'         => 'https://shop.example.de/pinegrap/integration.php',
		'mcp'         => 'https://shop.example.de/pinegrap/mcp.php',
		'mcp_compact' => 'https://shop.example.de/pinegrap/mcp_compact.php',
		'start_texts' => array('computer' => 'You are an agent.', 'cloud' => 'You are an agent.')
	)), $cards);
}

function api_app_new_window_test_html($connect = null)
{
	return api_app_new_view(api_app_new_window_test_cards(), '<div class="api-perm"></div>', 'note', $connect);
}

// What the script's rules answer; null without node.
function api_app_new_window_test_js($expression)
{
	exec('node --version 2>&1', $version, $status);

	if ($status !== 0) { return null; }

	$script = 'var r=require(' . json_encode(realpath(PG_FUNCTIONS_DIR) . '/assets/js/api_app_new.js') . ');console.log(JSON.stringify(' . $expression . '))';
	$file = tempnam(sys_get_temp_dir(), 'pgnew');
	file_put_contents($file, $script);
	$output = array();
	exec('node ' . escapeshellarg($file) . ' 2>&1', $output, $status);
	unlink($file);

	return ($status === 0) ? json_decode(implode("\n", $output), true) : implode("\n", $output);
}

function test_api_app_new_window_is_a_dialog_with_the_step_line()
{
	$html = api_app_new_window_test_html();

	pg_assert_contains('<dialog class="dialog md-down:dialog-fullscreen" id="api_new" aria-labelledby="api_new_title" style="--bs-dialog-width:760px"', $html, 'a window 760 px wide, a full sheet on a phone');
	pg_assert_true(!preg_match('/class="[^"]*\bdrawer/', $html), 'no part of a drawer is left');

	foreach (array('dialog-header', 'dialog-body', 'dialog-footer', 'dialog-title') as $part) {
		pg_assert_contains($part, $html, $part);
	}

	pg_assert_contains('<ol class="stepper pg-steps" id="n_steps"', $html, 'the look\'s Step line');
	pg_assert_same(3, substr_count($html, '<span class="pg-steps-name">'), 'three names');
	pg_assert_same(1, substr_count($html, 'aria-current="step"'), 'one current step');

	$screen = api_app_new_window_test_source('api_settings.php');
	pg_assert_contains('data-bs-toggle="dialog" data-bs-target="#api_new"', $screen, 'New Application opens the window');
	pg_assert_same(0, substr_count($screen, 'pgUI.drawer'), 'the screen opens no drawer');

	$line = api_app_new_steps_html(3);
	pg_assert_same(2, substr_count($line, 'stepper-item is-done"'), 'on Connect the two before it are done');
	pg_assert_same(2, preg_match_all('/data-step-done>/', $line), 'and say so to a screen reader');
}

function test_api_app_new_window_connect_order()
{
	$html = api_app_new_window_test_html(api_app_new_window_test_step('own'));
	$last = 0;

	foreach (array(
		'id="nc_token_label"',
		'PINEGRAP_TOKEN</code>',
		'For a program that asks for a single token.',
		'id="nc_token" hidden>pgkt_pg_live_abc123.sk_live_topsecret</code>',
		'data-reveal="nc_token"',
		'class="pg-button pg-button-fill pg-button-sm api-copy" id="nc_token_copy"',
		'Copy as an environment variable line',
		'<details class="pg-start-advanced mt-5" id="n_pair">',
		'If you need the key and the secret apart',
		'For a program that asks for two values, such as a storefront.</span></summary>',
		'id="nc_key"',
		'id="nc_secret" hidden>sk_live_topsecret</code>',
		'<ol class="stepper pg-stepper-cards mb-0">',
		'id="n_done_ack"',
		'I copied the token',
		'Once closed, the token is not shown again.',
		'id="n_done" disabled'
	) as $part) {
		$at = strpos($html, $part);
		pg_assert_true(($at !== false) && ($at > $last), $part . ' stands in its place');
		$last = (int) $at;
	}

	pg_assert_contains('id="nc_env" hidden>PINEGRAP_TOKEN=pgkt_pg_live_abc123.sk_live_topsecret</code>', $html, 'the line a .env file takes');
	pg_assert_same(1, substr_count(substr($html, strpos($html, 'id="n_step_3"'), strpos($html, 'dialog-footer') - strpos($html, 'id="n_step_3"')), 'pg-button-fill'), 'the token\'s Copy is the filled button of the step');
	pg_assert_same(0, substr_count($html, 'I have copied the secret'), 'one tick, for the token');
	pg_assert_contains('data-done="1" data-done-rotated="0"', $html);
	pg_assert_contains('data-pg-form-saved', $html, 'the form keeper is told that the save went through');
}

function test_api_app_new_window_new_secret_opens_connect_alone()
{
	$connect = api_app_new_window_test_step('', array('rotated' => true));

	pg_assert_true($connect['rotated'] && $connect['ack']);
	pg_assert_contains('A new secret was issued', $connect['sub'], 'the head says what happened');
	pg_assert_contains('data-done-rotated="1"', api_app_new_window_test_html($connect), 'the script leaves the Step line out');
	pg_assert_contains('id="nc_token" hidden>', $connect['html']);
}

// A start without a secret says what connects instead, and never speaks of
// a token to copy.
function test_api_app_new_window_starts_without_a_token()
{
	foreach (array('signin' => 'https://shop.example.de/pinegrap/mcp.php', 'devices' => 'POST https://shop.example.de/pinegrap/integration.php/auth/login') as $start => $address) {
		$connect = api_app_new_window_test_step($start);
		$html = api_app_new_window_test_html($connect);

		pg_assert_true(!$connect['ack'], $start . ': Close waits for nothing');
		pg_assert_contains($address, $connect['html'], $start . ': the address that connects it');
		pg_assert_contains('There is no secret to copy here', $connect['html'], $start . ' says so');

		foreach (array('nc_token', 'nc_env', 'nc_secret', 'n_pair', 'n_done_ack"', 'PINEGRAP_TOKEN', 'I copied the token', 'the token is not shown again', 'id="n_done" disabled') as $part) {
			pg_assert_same(0, substr_count($html, $part), $start . ' has no ' . $part);
		}
	}

	pg_assert_contains('client_key', api_app_new_window_test_step('devices')['html'], 'the app\'s key, which is no secret');
}

function test_api_app_new_window_every_card_with_a_secret_shows_the_token_first()
{
	foreach (api_app_new_window_test_cards() as $id => $card) {
		if (!$card['secret']) { continue; }

		$html = api_app_new_window_test_step($id)['html'];
		pg_assert_true(strpos($html, 'id="nc_token"') < strpos($html, 'id="nc_key"'), $id . ': the token before the key');
		pg_assert_same(($id === 'automation') ? 1 : 0, substr_count($html, 'id="n_pair" open>'), $id . ': only a side that takes the pair alone opens the fold');
	}

	$platform = api_app_new_window_test_step('automation')['html'];
	pg_assert_contains('asks for these three values', $platform);
	pg_assert_true(strpos($platform, 'id="nc_site"') > strpos($platform, 'id="n_pair"'), 'the three values stand together');
	pg_assert_same(0, substr_count($platform, 'Bearer TOKEN" '), 'and its steps offer no token');
	pg_assert_same(0, substr_count($platform, 'Or sign in with HTTP Basic'));
}

function test_api_app_new_window_guide_names_the_token_first()
{
	$guide = api_app_guides(array('site' => 'https://shop.example.de', 'api' => 'https://shop.example.de/pinegrap/integration.php'))['key_secret'];
	$ids = array_column($guide['steps'], 'value_id');

	pg_assert_same(array('site', 'token_try', 'curl', ''), $ids, 'the address, the token, then the pair');
	pg_assert_same('curl -H "Authorization: Bearer TOKEN" "https://shop.example.de/pinegrap/integration.php/meta"', $guide['steps'][1]['value']);
}

// What Create posts is what it posted from the sheet.
function test_api_app_new_window_posts_the_same_names()
{
	$html = api_app_new_window_test_html(api_app_new_window_test_step('own'));

	preg_match_all('/<(?:input|select|textarea|button)\b[^>]*\sname="([^"]+)"/', $html, $names);

	pg_assert_same(array('token', 'api_action', 'kind', 'start', 'name', 'description', 'ip_allowlist', 'rate_limit_per_min'), array_values(array_unique($names[1])), 'nothing added and nothing lost; the tick has no name');
	pg_assert_contains('<form method="post" action="api_settings.php"', $html);
	pg_assert_contains('name="api_action" value="create"', $html);
}

// Every refusal of the create branch hands back what was typed.
function test_api_app_new_window_refused_create()
{
	$source = api_app_new_window_test_source('api_settings.php');
	$branch = substr($source, strpos($source, "if (\$action === 'create') {"));
	$branch = substr($branch, 0, strpos($branch, "} elseif (\$action === 'update'"));

	pg_assert_same(6, substr_count($branch, 'api_app_new_refused($_POST, '), 'the name, the fields, the sign-in application, the e-mail part, the return addresses, the write');

	$post = array('start' => 'own', 'name' => 'Berlin', 'description' => 'Lager', 'ip_allowlist' => 'nope', 'rate_limit_per_min' => '9000',
		'scope' => array('orders' => 'write', 'other' => 'read'), 'token' => 'csrf', 'secret' => 'x');
	$typed = api_app_new_typed($post, 'ip', array('orders', 'products'), array(), 'Not an IP address');

	pg_assert_same(2, $typed['step']);
	pg_assert_same('n_ip', $typed['focus']);
	pg_assert_same('Not an IP address', $typed['message']);
	pg_assert_same('own', $typed['start']);
	pg_assert_same(array('orders' => 'write', 'products' => ''), $typed['values']['scopes']);
	pg_assert_same(array('Berlin', 'Lager', 'nope', '9000'), array($typed['values']['name'], $typed['values']['description'], $typed['values']['ip'], $typed['values']['rate']));
	pg_assert_same(0, substr_count(json_encode($typed), 'csrf'), 'only the fields of the form');

	pg_assert_same(1, api_app_new_typed($post, 'start', array(), array())['step'], 'a refused starting point goes back to the cards');
	pg_assert_same('n_name', api_app_new_typed(array(), 'name', array(), array())['focus']);
	pg_assert_same('', api_app_new_typed(array('start' => array('own')), 'write', array(), array())['start'], 'an array is no starting point');
}

function test_api_app_new_window_script_rules()
{
	$states = api_app_new_window_test_js('[1,2,3].map(function(s){return r.stepState(s,2)})');

	if ($states === null) { return; }

	pg_assert_same(array('done', 'current', 'later'), $states);
	pg_assert_same(array(true, false, true, true), api_app_new_window_test_js('[r.mayClose(false,true,false),r.mayClose(true,true,false),r.mayClose(true,true,true),r.mayClose(true,false,false)]'),
		'only a token on show without the tick keeps the window');
}

function test_api_app_new_window_token_goes_nowhere()
{
	$script = api_app_new_window_test_source('assets/js/api_app_new.js');

	foreach (array('localStorage', 'sessionStorage', 'pushState', 'replaceState', 'location', 'console.', 'beforeunload', 'fetch(') as $way) {
		pg_assert_same(0, substr_count($script, $way), 'the script has no ' . $way);
	}

	pg_assert_contains("'pagehide'", $script, 'leaving takes the values out, so Back shows a page without them');

	pg_assert_contains("if (!touched) { focusStep(); }", $script, 'the opened window takes no focus from a person already typing in it');
	pg_assert_contains("form.addEventListener('keydown'", $script, 'Return in step 1 moves on, before the browser checks the hidden name');
	pg_assert_contains('pgAppAccess.refreshAll()', $script, 'the counts follow the rows a script ticks');

	$html = api_app_new_window_test_html(api_app_new_window_test_step('own'));
	pg_assert_true(!preg_match('/<[^>]*(?:value|href|data-[a-z-]+)="[^"]*topsecret/', $html), 'the token is text of the page, in no attribute');
}

// Where the clipboard is refused the value is put on show, selected, and the
// sentence is seen, not only heard.
function test_api_app_new_window_copy_refused()
{
	$screen = api_app_new_window_test_source('api_settings.php');

	pg_assert_contains('selection.selectAllChildren(source);', $screen);
	pg_assert_true(strpos($screen, 'source.hidden = false;') < strpos($screen, 'selection.selectAllChildren(source);'), 'a hidden value cannot be selected');
	pg_assert_contains('status.classList.remove("visually-hidden");', $screen);
}

// Step 3 opens over the page's notice, so a part refused after the
// application was made is said in it: "Agent in a channel" with a taken
// handle showed the agent's guide as if the agent were there.
function test_api_app_new_window_step_3_says_what_was_refused()
{
	$step = api_app_new_window_test_step('agent', array('problems' => array('The agent was not made: @a&amp;b is taken.')));

	pg_assert_contains('aria-hidden="true"></i>The agent was not made: @a&amp;b is taken.</div>', $step['html'], 'the sentence');
	pg_assert_true(strpos($step['html'], 'is taken.') < strpos($step['html'], 'pgkt_'), 'above the token');
	pg_assert_false(strpos(api_app_new_window_test_step('agent')['html'], 'bi-exclamation-triangle me-1') !== false, 'nothing when all was made');
	pg_assert_contains("['problems'] = \$made_problems", api_app_new_window_test_source('api_settings.php'), 'handed over by Create');
}
