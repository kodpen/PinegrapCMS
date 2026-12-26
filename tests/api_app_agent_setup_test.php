<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for Connect of an agent in a channel
 * (includes/api/app_agent_setup.php): the two ways an agent runs with their
 * steps and sketch, the host a cloud environment allows, the one button that
 * copies the start text, and the switch between the ways.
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

require_once(PG_FUNCTIONS_DIR . '/includes/api/app_guides.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/app_agent_setup.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/app_drawer_view.php');

function api_app_agent_setup_test_ways($api = 'https://shop.example.de/pinegrap/integration.php', $texts = array('computer' => 'KNOCK TEXT', 'cloud' => 'POLL TEXT'))
{
	return api_app_agent_ways($api, $texts);
}

function test_api_app_agent_host()
{
	pg_assert_same(array('host' => 'shop.acme.de', 'reachable' => true), api_app_agent_host('https://Shop.acme.de:8443/pinegrap/integration.php'), 'the host alone');
	pg_assert_same(true, api_app_agent_host('https://93.184.216.34/x')['reachable'], 'a public address');

	foreach (array('http://shop.acme.de/', 'https://localhost/', 'https://intranet/', 'https://pinegrap.local/', 'https://shop.test/', 'https://192.168.1.4/', 'https://10.0.0.8/', 'https://127.0.0.1:8000/', 'https://[::1]/', 'https://[fd00::1]/', '') as $address) {
		pg_assert_same(false, api_app_agent_host($address)['reachable'], 'no cloud reaches ' . $address);
	}
}

function test_api_app_agent_ways_steps_and_sketch_agree()
{
	$ways = api_app_agent_setup_test_ways('https://shop.acme.de/pinegrap/integration.php');

	pg_assert_same(array('computer', 'cloud'), array_keys($ways), 'the computer first');

	foreach ($ways as $way => $item) {
		pg_assert_same(4, count($item['steps']), $way . ': four steps');
		$steps = array_unique(array_diff(array_column($item['rows'], 'step'), array(0)));
		sort($steps);
		pg_assert_same(array(1, 2, 3), $steps, $way . ': every step before the start text has its rows');
		pg_assert_true(in_array('PINEGRAP_TOKEN', array_column($item['rows'], 'value'), true), $way . ': the token\'s variable');
		pg_assert_same('', $item['warning']);
	}

	pg_assert_true(in_array('shop.acme.de', array_column($ways['cloud']['rows'], 'value'), true), 'the allowed domain is the site\'s host');
	pg_assert_same('shop.acme.de', $ways['cloud']['steps'][1]['value']);

	$local = api_app_agent_setup_test_ways('http://localhost/pinegrap/integration.php');
	pg_assert_true($local['cloud']['warning'] !== '', 'a site no cloud reaches says so');
	pg_assert_same('', $local['computer']['warning']);
}

function test_api_app_agent_setup_draws_one_copy_button_and_prints_no_text()
{
	$html = api_app_agent_setup_html(api_app_agent_setup_test_ways(), 'ng');

	pg_assert_same(1, substr_count($html, 'aria-pressed="true"'), 'one way chosen');
	pg_assert_contains('data-agent-way="computer" aria-pressed="true"', $html);
	pg_assert_contains('data-way-pane="cloud" hidden', $html);
	pg_assert_same(1, substr_count($html, lang('Copy the start text')), 'one button');
	pg_assert_contains('data-copy="#ng_start_computer"', $html, 'which copies the chosen way\'s text');
	pg_assert_contains('id="ng_start_computer" data-way-start hidden>KNOCK TEXT</code>', $html, 'the text is not on show');
	pg_assert_contains('id="ng_start_cloud" data-way-start hidden>POLL TEXT</code>', $html);
	pg_assert_same(0, substr_count($html, ' name="'), 'the choice posts nothing');

	preg_match_all('/ id="([^"]+)"/', $html, $ids);
	pg_assert_same(count($ids[1]), count(array_unique($ids[1])), 'no id twice');

	$bare = api_app_agent_setup_html(api_app_agent_setup_test_ways('https://shop.acme.de/', array()), 'ng');
	pg_assert_same(0, substr_count($bare, 'data-way-start'), 'without the Workspace there is nothing to copy');
	pg_assert_contains(h(lang('The start text comes with the Workspace: switch it on to give an agent a channel.')), $bare, 'and the step says so');
}

function test_api_app_agent_setup_names_no_product()
{
	$html = api_app_agent_setup_html(api_app_agent_setup_test_ways(), 'ng');

	pg_assert_same(0, preg_match('/claude|chatgpt|openai|anthropic|<img/i', $html));
}

// A new secret of an application that has an agent opens the same set-up.
function test_api_app_agent_setup_after_a_new_secret()
{
	$screen = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/api_settings.php');

	pg_assert_contains("'start'   => (api_app_agent_ready(\$user) && ws_agent_app_setup_agent(\$app_id)) ? 'agent' : '',", $screen);
}

// The switch, on a page of the set-up's own markup.
function test_api_app_agent_setup_switch()
{
	$script = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/api_app_new.js');

	foreach (array('[data-agent-way]', '[data-way-pane]', '[data-way-line]', '[data-way-start]', "'_start_' + way") as $part) {
		pg_assert_contains($part, $script);
	}

	pg_assert_true(strpos($script, "closest('[data-agent-way]')") < strpos($script, "getElementById('api_new')"), 'bound for the application window too');
}
