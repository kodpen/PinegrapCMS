<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Site Settings > Assistants and agents, the row Site keeper in its forms:
 * not set up, running, paused and not offered. Its duties and its day come
 * when the row opens, and its Pause and Go on make the move of the keeper's
 * own switch.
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

if (!defined('PG_SETTINGS_ENTRY')) {
	define('PG_SETTINGS_ENTRY', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/settings/later.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/agents_settings.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistants_list.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_card.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_running.php');
require_once(__DIR__ . '/helpers/source_reader.php');
require_once(__DIR__ . '/helpers/php_run.php');

function settings_keeper_row_test_facts($more = array())
{
	return $more + array(
		'duties'    => array(array('key' => 'a1'), array('key' => 'a2')),
		'on'        => true,
		'allowance' => array('from' => 'setting', 'day' => 300, 'used' => 60, 'share' => 30),
		'reason'    => array('text' => '', 'settings' => ''),
	);
}

function settings_keeper_row_test_html($facts = array(), $rows = null)
{
	return ws_site_keeper_row_html(settings_keeper_row_test_facts($facts), ($rows !== null) ? $rows : array(
		array('icon' => 'bi-search', 'name' => '<i>Watch</i>', 'line' => 'Every day at 9:00', 'last' => 'Last run: today', 'pill' => array('label' => 'Done', 'tone' => 'teal')),
	), 'the_form');
}

// Nothing of the keeper is set in the pane, and Save stays the one filled
// button of its dialog.
function settings_keeper_row_test_is_quiet($html, $form)
{
	pg_assert_same(0, preg_match('/pg-button-fill|pg-button-danger|<input|<select|<textarea|<form/i', $html), $form . ': quiet buttons, and no field');
}

function test_settings_keeper_row_not_set_up()
{
	$html = ws_site_keeper_card_html(ws_site_keeper_new_html());

	settings_keeper_row_test_is_quiet($html, 'not set up');
	pg_assert_contains('id="pgset-ws-keeper"', $html, 'the card keeps its id');
	pg_assert_contains(h(ws_site_keeper_sentence()), $html);
	pg_assert_same(1, substr_count($html, h(lang('Set up the Site keeper'))));
	pg_assert_same(1, substr_count($html, 'href="site_keeper.php"'));
	pg_assert_contains('data-bs-target="#pgset-ws-keeper-guide"', $html, 'How does this work?');
	pg_assert_same(count(ws_keeper_ready_duties()), substr_count($html, '<li class="pg-pill'), 'its ready duties as chips');

	foreach (ws_keeper_ready_duties() as $duty) {
		pg_assert_contains(h($duty['label']), $html);
	}
}

function test_settings_keeper_row_running()
{
	$html = settings_keeper_row_test_html();

	settings_keeper_row_test_is_quiet($html, 'running');
	pg_assert_contains('&lt;i&gt;Watch&lt;/i&gt;', $html);

	foreach (array('Every day at 9:00', 'Last run: today', 'pg-tone-teal">Done', 'aria-valuenow="20"', h(lang('Open the Site keeper')), 'name="ws_keeper_pause"', 'form="the_form"') as $part) {
		pg_assert_contains($part, $html);
	}

	pg_assert_same(false, strpos($html, 'ws_keeper_go_on'));
	pg_assert_same(false, strpos($html, h(lang('Set up the Site keeper'))));
	pg_assert_same(false, strpos($html, 'class="alert'), 'no note while it works');
	pg_assert_same(false, strpos($html, 'ws_site_keeper_duty_'), 'a duty is changed on the keeper\'s own screen');
	pg_assert_contains(h(lang('It has no duty now, so it does nothing.')), settings_keeper_row_test_html(array(), array()));
}

function test_settings_keeper_row_paused()
{
	$html = settings_keeper_row_test_html(array('on' => false));

	settings_keeper_row_test_is_quiet($html, 'paused');
	pg_assert_contains(h(lang('Paused: no duty starts and one at work stops. Its permission stays as it is.')), $html);
	pg_assert_contains('name="ws_keeper_go_on"', $html);
	pg_assert_same(false, strpos($html, 'ws_keeper_pause'));
	pg_assert_same(false, strpos($html, h(lang('Set up the Site keeper'))), 'a paused keeper is set up');
	pg_assert_contains('&lt;i&gt;Watch&lt;/i&gt;', $html, 'in the running form');
}

function test_settings_keeper_row_draws_no_bar_of_an_unread_day()
{
	pg_assert_same(false, strpos(settings_keeper_row_test_html(array('allowance' => array('from' => 'unread', 'day' => 0, 'used' => 0, 'share' => 30))), 'progressbar'));
	pg_assert_same('', ws_keeper_use_html(array('from' => 'unread', 'day' => 0, 'used' => 0, 'share' => 30)));
}

// The shut row names the state; one that is on and starts nothing says why.
function test_settings_keeper_row_shut()
{
	$two = lang(array('string' => '{var:1} duties', 'vars' => 2));
	$why = array('text' => 'No key <b>', 'settings' => 'settings_ai.php?a=1&b=2');

	pg_assert_same(array('line' => $two, 'pill' => array(lang('On'), 'pg-tone-teal'), 'attention' => false), ws_site_keeper_fold(settings_keeper_row_test_facts()));
	pg_assert_same(array('line' => $two, 'pill' => array(lang('Paused'), 'pg-tone-gray'), 'attention' => false), ws_site_keeper_fold(settings_keeper_row_test_facts(array('on' => false))));
	pg_assert_same(array('line' => 'No key <b>', 'pill' => array(lang('On'), 'pg-tone-amber'), 'attention' => true), ws_site_keeper_fold(settings_keeper_row_test_facts(array('reason' => $why))));
	pg_assert_same(lang('1 duty'), ws_site_keeper_fold(settings_keeper_row_test_facts(array('duties' => array(array('key' => 'a1')))))['line']);

	$html = settings_keeper_row_test_html(array('reason' => $why));
	pg_assert_contains('No key &lt;b&gt;', $html);
	pg_assert_contains('href="settings_ai.php?a=1&amp;b=2"', $html);
}

/**
 * The row's own functions over a stand-in keeper; $reads names what was read.
 *
 * @param string $script fills $out
 * @return mixed
 */
function settings_keeper_row_test_run($script)
{
	return pg_test_php_run('define("PG_FUNCTIONS_DIR", $pg_dir); define("PG_SITE_KEEPER_ID", 0); define("WS_SITE_KEEPER_OPEN", true); define("WS_SITE_KEEPER_ALONE", true);' . "\n" . <<<'PHP'
$offered = true; $may = true; $moved = array(); $reads = array(); $reason = '';
$plan = array('duties' => array(array('key' => 'a1', 'ready' => 'x', 'can' => true, 'name' => 'Watch', 'wakes' => array())));
$keeper = array('id' => 3, 'living' => true, 'state' => 'set_up', 'assistant' => 'ai', 'allowed' => $plan);
function lang($text) { return is_array($text) ? str_replace('{var:1}', (string) current((array) $text['vars']), $text['string']) : $text; }
function h($text) { return htmlspecialchars((string) $text, ENT_QUOTES); }
function read($what) { $GLOBALS['reads'][] = $what; }
function ws_site_keeper_ready() { return true; }
function ws_site_keeper_may($viewer) { return $GLOBALS['may']; }
function ws_site_keeper_offered() { return $GLOBALS['offered']; }
function ws_site_keeper() { return $GLOBALS['keeper']; }
function ws_site_keeper_assistant_refusal($key) { return ''; }
function ws_site_keeper_move($viewer, $to, $now) { $GLOBALS['moved'][] = $to; return array('ok' => $to !== 'refused' && empty($GLOBALS['refuse']), 'error' => 'No <b>'); }
function ws_keeper_permission($keeper) { return array('allowed' => $keeper['allowed'], 'proposed' => null); }
function ws_keeper_allowance($keeper, $now) { read('allowance'); return array('from' => 'setting', 'day' => 10, 'used' => 1, 'share' => 30); }
function ws_keeper_running_lack($key) { return null; }
function ws_keeper_running_stop($code, $use) { return $GLOBALS['reason']; }
function ws_keeper_start_code($keeper, $use, $people, $now) { return ''; }
function ws_keeper_stops($id) { read('stops'); return array('stops' => array()); }
function ws_keeper_last_runs() { read('runs'); return array(); }
function ws_keeper_figures($actor, $from, $to) { read('week'); return array(); }
function ws_keeper_paused_by($stops, $key) { return ''; }
function ws_keeper_ready_duties() { return array(); }
function ws_keeper_duty_called($duty) { return $duty['name']; }
function ws_keeper_duty_rhythm($viewer, $duty) { return 'daily'; }
function ws_keeper_duty_pill($duty, $last, $week, $paused) { return array('label' => 'Not run yet', 'tone' => 'gray'); }
function ws_keeper_use_html($use) { return '[use]'; }
function ws_assistants_help_html($key) { return '[help]'; }
function ws_assistant_own_button($form, $action, $class, $inner) { return '[' . $action . ']'; }
function pg_settings_later_html($url) { return '[later ' . $url . ']'; }
PHP
	. "\n" . preg_replace('/^<\?php|^\s*require_once\([^;]*\);$/m', '', (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_card.php'))
	. "\n" . '$out = array();' . "\n" . $script . "\n" . 'echo json_encode($out);');
}

// The first request reads no duty's run, no week and no pause; the opened
// row does.
function test_settings_keeper_row_reads_its_duties_when_it_opens()
{
	$out = settings_keeper_row_test_run('
		$part = ws_site_keeper_part(array(), "u", 5);
		$out["first"] = array($part["pill"], $part["guide"], strpos($part["html"], "[later u]") !== false, strpos($part["html"], "Watch"), $reads); $reads = array();
		$body = ws_site_keeper_row_part(array(), "f", 5);
		$out["opened"] = array(strpos($body, "Watch") !== false, strpos($body, "[keeper_pause]") !== false, $reads); $reads = array();
		$keeper["state"] = "paused"; $out["paused"] = array(ws_site_keeper_part(array(), "u", 5)["pill"][0], $reads, strpos(ws_site_keeper_row_part(array(), "f", 5), "[keeper_go_on]") !== false);');

	if ($out === null) {
		return;
	}

	pg_assert_same(array(array('On', 'pg-tone-teal'), false, true, false, array('allowance')), $out['first'] ?? $out);
	pg_assert_same(array(true, true, array('allowance', 'stops', 'runs', 'week')), $out['opened']);
	pg_assert_same(array('Paused', array(), true), $out['paused']);
}

// The opened row is drawn by settings_pane.php alone, where the pane's own
// files are not loaded.
function test_settings_keeper_row_loads_what_its_body_calls()
{
	pg_assert_contains("/includes/workspace/assistants_list.php'", pg_test_function_source('ws_site_keeper_row_html'));
}

// A row that needs attention arrives open: its body is read on the page, whose
// script stands above the row, and in the dialog, which draws the pane again.
function test_settings_keeper_row_arrives_open_and_is_read()
{
	$script = pg_settings_later_script();
	pg_assert_contains("document.addEventListener('DOMContentLoaded', wakeOpen)", $script);
	pg_assert_contains('setTimeout(window.pgSettingsLaterBound, 0)', $script);
}

// Nothing allowed yet, an ended one and none are all "not set up"; elsewhere
// the row is the sentence alone, and nobody else gets either.
function test_settings_keeper_row_takes_the_form_of_its_state()
{
	$out = settings_keeper_row_test_run('
		$form = function ($made) { $GLOBALS["keeper"] = $made; $part = ws_site_keeper_part(array(), "u", 5); return array(strpos($part["html"], "[help]") !== false, $part["pill"], $part["guide"], ws_site_keeper_row_part(array(), "f", 5)); };
		$whole = $keeper;
		$out["none"] = $form(null); $out["ended"] = $form(array("living" => false) + $whole); $out["unallowed"] = $form(array("allowed" => null) + $whole);
		$offered = false; $out["elsewhere"] = $form($whole); $part = ws_site_keeper_part(array(), "u", 5);
		$out["contact"] = array(substr_count($part["html"], "<a "), substr_count($part["html"], "href=\"https://www.kodpen.com/iletisim"), preg_match("/<button|pg-tone-|bi-lock|alert/", $part["html"]));
		$offered = true; $may = false; $keeper = $whole; $out["other"] = array(ws_site_keeper_part(array(), "u", 5), ws_site_keeper_row_part(array(), "f", 5));');

	if ($out === null) {
		return;
	}

	foreach (array('none', 'ended', 'unallowed') as $case) {
		pg_assert_same(array(true, null, true, null), $out[$case] ?? $out, $case);
	}

	pg_assert_same(array(false, null, false, null), $out['elsewhere']);
	pg_assert_same(array(1, 1, 0), $out['contact']);
	pg_assert_same(array(null, null), $out['other']);
}

function test_settings_keeper_row_presses_the_keepers_own_switch()
{
	$out = settings_keeper_row_test_run('
		class form { public $said = array(); function add_notice($text) { $this->said[] = $text; } }
		$form = new form; $warned = array(); $warn = function ($text) use (&$warned) { $warned[] = $text; };
		ws_site_keeper_row_post(array(), false, $form, $warn, 5); ws_site_keeper_row_post(array(), true, $form, $warn, 5);
		$refuse = true; ws_site_keeper_row_post(array(), true, $form, $warn, 5);
		$out = array($moved, count($form->said), $warned);');

	if ($out === null) {
		return;
	}

	pg_assert_same(array(array('paused', 'set_up', 'set_up'), 2, array('No &lt;b&gt;')), $out, 'a refusal is told, escaped');

	$save = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/settings/workspace_assistants.save.php');
	pg_assert_contains("array('keeper_pause' => false, 'keeper_go_on' => true)", $save);
}

// The digest is told in its own row, Daily digest, and not again in the
// drawer of Claude's settings.
function test_settings_keeper_group_tells_the_digest_once()
{
	$drawer = pg_test_function_source('ws_claude_drawer_html');
	pg_assert_true($drawer !== '');
	pg_assert_same(0, preg_match('/digest/i', $drawer));
}
