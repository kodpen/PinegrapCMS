<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The line under an application's "Requests per minute" that names the
 * firewall's own limit (includes/api/app_rate_note.php): when there is one,
 * in both windows, and shown by the screen's script only while the number
 * typed is above it.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_API_PANEL')) {
	define('PG_API_PANEL', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/api/app_drawer_view.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/app_new_view.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/app_rate_note.php');

function test_api_app_rate_note_only_a_limit_that_refuses()
{
	pg_assert_same(300, api_app_rate_site_limit('block', 1, 300));
	pg_assert_same(0, api_app_rate_site_limit('monitor', 1, 300), 'Monitor mode refuses nothing');
	pg_assert_same(0, api_app_rate_site_limit('off', 1, 300));
	pg_assert_same(0, api_app_rate_site_limit('block', 0, 300), 'Rate limiting off');
	pg_assert_same('', api_app_rate_note_html('d', 0, 'settings_firewall.php'));
}

function test_api_app_rate_note_says_the_number_and_the_place()
{
	$html = api_app_rate_note_html('d', 300, 'settings_firewall.php#pgset-limits');

	pg_assert_contains('make 300 requests a minute', $html);
	pg_assert_contains('data-pg-rate-note="d_rate" data-over="300" hidden>', $html);
	pg_assert_contains('href="settings_firewall.php#pgset-limits"', $html);
	pg_assert_contains('All Requests', $html);

	$plain = api_app_rate_note_html('d', 300, '');
	pg_assert_contains('All Requests', $plain, 'the place is named to a person who may not open it');
	pg_assert_same(false, strpos($plain, '<a '), 'no link to a screen that refuses them');
}

function test_api_app_rate_note_stands_at_both_fields()
{
	pg_assert_contains('NOTE-D', api_app_drawer_advanced_html('', 'NOTE-D'));
	pg_assert_contains('NOTE-N', api_app_new_view(array(), '', '', null, '', 'NOTE-N'));

	$screen = (string) file_get_contents(PG_FUNCTIONS_DIR . '/api_settings.php');
	pg_assert_contains("api_app_rate_note_html('d', \$rate_site_limit, \$rate_site_url)", $screen);
	pg_assert_contains("api_app_rate_note_html('n', \$rate_site_limit, \$rate_site_url)", $screen);
}

function test_api_app_rate_note_shows_above_the_limit()
{
	@exec('node --version 2>&1', $out, $status);

	if ($status !== 0) {
		return;
	}

	$file = tempnam(sys_get_temp_dir(), 'pgrate') . '.js';
	file_put_contents($file, "const on={};const field={value:''};const note={hidden:true,getAttribute:n=>({'data-pg-rate-note':'d_rate','data-over':'300'})[n]};
global.window=global;window.document={readyState:'complete',getElementById:i=>i==='d_rate'?field:null,querySelectorAll:s=>s==='[data-pg-rate-note]'?[note]:[],addEventListener:(t,f)=>{(on[t]=on[t]||[]).push(f)}};
require(" . json_encode(PG_FUNCTIONS_DIR . '/assets/js/api_app_access.js') . ");
const seen=['','120','300','301','6000','abc'].map(v=>{field.value=v;on.input.forEach(f=>f({}));return !note.hidden});
field.value='1000';note.hidden=true;window.pgAppAccess.refreshAll();seen.push(!note.hidden);console.log(JSON.stringify(seen));");
	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $status);
	unlink($file);

	pg_assert_same('[false,false,false,true,true,false,true]', implode("\n", $out));
}
