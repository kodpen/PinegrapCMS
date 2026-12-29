<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Site keeper's strip at the foot of the new dashboard's
 * greeting card (includes/dashboard/v2/keeper_strip.php): who is drawn one
 * and what is read for the others, its three forms, its one button and its
 * place in the card.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('TIME_FORMAT')) {
	define('TIME_FORMAT', 'twenty_four_hours');
}

require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/keeper_strip.php');
require_once(__DIR__ . '/helpers/php_run.php');
require_once(__DIR__ . '/helpers/source_reader.php');
require_once(__DIR__ . '/helpers/function_text.php');

function dashboard_v2_keeper_test_facts($more = array(), $use = array())
{
	return $more + array('on' => true, 'reason' => '', 'runs' => 2, 'changes' => 4, 'waits' => 0, 'next' => 0, 'allowance' => $use + array('from' => 'setting', 'day' => 600, 'used' => 220));
}

/**
 * The strip of a person in a PHP of its own, whose workspace files are empty
 * and whose keeper functions answer from $case and note that they were asked.
 *
 * @param array $case what differs from an administrator's running keeper
 * @return array|null html, asked (names of the functions called); null when
 *                    PHP cannot be started again
 */
function dashboard_v2_keeper_test_run($case)
{
	$case += array('role' => 0, 'workspace' => true, 'offered' => true, 'ready' => true, 'member' => true, 'living' => true, 'state' => 'set_up', 'allowed' => true, 'from' => 'setting', 'refusal' => '', 'lack' => '', 'code' => '', 'paused' => array(), 'keeper' => true);

	$own = pg_test_function_text('includes/workspace/site_keeper.php', 'ws_site_keeper_may') . "\n"
		. pg_test_function_text('includes/workspace/site_keeper_wakes_card.php', 'ws_keeper_wakes_with_single') . "\n"
		. pg_test_function_text('includes/workspace/site_keeper_running.php', 'ws_keeper_wakes_ahead') . "\n"
		. pg_test_function_text('includes/workspace/site_keeper_running.php', 'ws_keeper_running_stop') . "\n"
		. pg_test_function_text('includes/workspace/site_keeper_allowance.php', 'ws_keeper_stop_sentence') . "\n";

	return pg_test_php_run('$case = ' . var_export($case, true) . ";\n" . $own . <<<'PHP'
define('PG_SITE_KEEPER_ID', 99); define('REAL_DIR', $pg_dir);
$dir = sys_get_temp_dir() . '/pgstrip' . getmypid(); mkdir($dir . '/includes/workspace', 0700, true); define('PG_FUNCTIONS_DIR', $dir);
$files = array('bootstrap', 'site_keeper', 'site_keeper_running', 'site_keeper_summary', 'site_keeper_wakes_card', 'site_keeper_card');
foreach ($files as $file) { file_put_contents($dir . '/includes/workspace/' . $file . '.php', "<?php\n"); }
register_shutdown_function(function () use ($dir, $files) {
	foreach ($files as $file) { unlink($dir . '/includes/workspace/' . $file . '.php'); }
	rmdir($dir . '/includes/workspace'); rmdir($dir . '/includes'); rmdir($dir);
});
$asked = array();
function asked($name, $answer) { $GLOBALS['asked'][] = $name; return $answer; }
function lang($text) { return is_array($text) ? preg_replace_callback('/\{(var|suffix):(\d)\}/', function ($m) use ($text) { return ((array) $text[($m[1] === 'var') ? 'vars' : 'suffix'])[$m[2] - 1]; }, $text['string']) : $text; }
function h($text) { return htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8'); }
function pg_format_number($number) { return (string) $number; }
function pg_short_time_text($at) { return 'at ' . $at; }
function ws_enabled() { return asked('workspace', $GLOBALS['case']['workspace']); }
function ws_site_keeper_offered() { return asked('offered', $GLOBALS['case']['offered']); }
function ws_site_keeper_ready() { return asked('ready', $GLOBALS['case']['ready']); }
function ws_viewer($user) { return asked('viewer', array('id' => 7, 'member' => $GLOBALS['case']['member'], 'role' => $user['role'])); }
function ws_site_keeper() { $case = $GLOBALS['case']; return asked('keeper', $case['keeper'] ? array('id' => 3, 'living' => $case['living'], 'state' => $case['state'], 'assistant' => 'ai') : null); }
function ws_keeper_permission() { return asked('permission', array('allowed' => $GLOBALS['case']['allowed'] ? array('duties' => array(array('key' => 'a1'), array('key' => 'a2'))) : null)); }
function ws_keeper_allowance() { return asked('allowance', array('from' => $GLOBALS['case']['from'], 'day' => 600, 'used' => 220, 'starts_at' => 500)); }
function ws_keeper_figures($actor, $from, $to) { return asked('figures ' . $actor . ' ' . $from . ' ' . $to, array('a1' => array('runs' => 1, 'changes' => 3, 'waits' => 1), 'a2' => array('runs' => 1, 'changes' => 1, 'waits' => 0))); }
function ws_site_keeper_assistant_refusal() { return asked('refusal', $GLOBALS['case']['refusal']); }
function ws_keeper_running_lack($key) { $lack = asked('lack ' . $key, $GLOBALS['case']['lack']); return ($lack === '') ? null : array('text' => $lack, 'settings' => 'settings.php'); }
function ws_keeper_start_code($keeper, $allowance, $estimate, $now) { return asked('code ' . $estimate . ' ' . $now, $GLOBALS['case']['code']); }
function ws_site_keeper_next_wakes() { return asked('wakes', array('a1' => 1500, 'a2' => 2000, 'gone' => 1200)); }
function ws_site_keeper_wakes_waiting() { return asked('waiting', array()); }
function ws_keeper_stops() { return asked('stops', array('stops' => array('paused' => $GLOBALS['case']['paused']))); }
function ws_site_keeper_sentence_html() { return 'WHAT IT DOES'; }
require REAL_DIR . '/includes/dashboard/v2/keeper_strip.php';
$html = pg_dashboard_v2_keeper_strip(array('id' => 7, 'role' => $case['role']), 1000);
echo json_encode(array('html' => $html, 'asked' => $asked));
PHP
	);
}

// Of a person who is drawn no strip nothing of the keeper is asked: a role
// other than administrator is refused before the workspace is looked at.
function test_dashboard_v2_keeper_strip_asks_nothing_for_the_others()
{
	$cases = array(
		'Designer'      => array(array('role' => 1), array()),
		'Manager'       => array(array('role' => 2), array()),
		'user'          => array(array('role' => 3), array()),
		'no workspace'  => array(array('workspace' => false), array('workspace')),
		'not offered'   => array(array('offered' => false), array('workspace', 'offered')),
		'not installed' => array(array('ready' => false), array('workspace', 'offered', 'ready')),
		'no member'     => array(array('member' => false), array('workspace', 'offered', 'ready', 'viewer')),
	);

	foreach ($cases as $name => $case) {
		$ran = dashboard_v2_keeper_test_run($case[0]);

		if ($ran === null) {
			return;
		}

		pg_assert_same(array('html' => '', 'asked' => $case[1]), $ran, $name);
	}

	pg_assert_same('', pg_dashboard_v2_keeper_strip(array(), 1000), 'a row without a role is no administrator');
}

function test_dashboard_v2_keeper_strip_forms_of_an_administrator()
{
	$on = dashboard_v2_keeper_test_run(array());

	if ($on === null) {
		return;
	}

	pg_assert_contains('>Running</span>', $on['html']);
	pg_assert_contains('2 jobs run today · 4 changes made · 1 waiting for you · Next wake: at 1500<', $on['html'], 'a wake of a duty that is no longer allowed is not the next one');
	pg_assert_contains('220 of 600 tokens', $on['html']);
	pg_assert_true(in_array('figures 99 500 1001', $on['asked'], true), 'the figures are those since the start of the day');

	pg_assert_contains('Next wake: at 2000<', dashboard_v2_keeper_test_run(array('paused' => array('a1' => 1)))['html'], 'a duty that is paused does not wake');
	pg_assert_same(false, strpos(dashboard_v2_keeper_test_run(array('refusal' => 'It is off.'))['html'], 'Next wake'), 'an assistant that may not work wakes for nothing');

	// A day whose share cannot be read has no bar, whatever the state.
	foreach (array('set_up', 'paused') as $state) {
		$unread = dashboard_v2_keeper_test_run(array('from' => 'unread', 'state' => $state))['html'];
		pg_assert_same(array(0, 0, 1), array(substr_count($unread, 'progressbar'), substr_count($unread, 'tokens'), substr_count($unread, '<a ')), $state);
	}

	$paused = dashboard_v2_keeper_test_run(array('state' => 'paused'));
	pg_assert_contains('>Paused</span>', $paused['html']);
	pg_assert_contains('>Paused: no duty starts and one at work stops. Its permission stays as it is.<', $paused['html']);
	pg_assert_contains('220 of 600 tokens', $paused['html'], 'a paused keeper still shows the use of the day');
	pg_assert_same(array(1, 0), array(substr_count($paused['html'], '<a '), substr_count($paused['html'], 'Set up the Site keeper')));
	pg_assert_same(array(), array_values(array_intersect(array('wakes', 'waiting', 'stops', 'figures 99 500 1001'), $paused['asked'])));

	foreach (array('never set up' => array('keeper' => false), 'ended' => array('living' => false), 'left half way' => array('allowed' => false), 'paused before it was allowed' => array('allowed' => false, 'state' => 'paused')) as $name => $case) {
		$none = dashboard_v2_keeper_test_run($case);
		pg_assert_contains('>Set up the Site keeper</a>', $none['html'], $name);
		pg_assert_contains('WHAT IT DOES', $none['html'], $name);
		pg_assert_same(array(1, 0, 0), array(substr_count($none['html'], '<a '), substr_count($none['html'], 'pg-pill'), substr_count($none['html'], 'progressbar')), $name);
		pg_assert_same(false, in_array('allowance', $none['asked'], true), $name);
	}
}

// A keeper that is on while no duty can start says why, in the words and the
// order of its own screen's band, and is not green.
function test_dashboard_v2_keeper_strip_says_why_nothing_starts()
{
	$cases = array(
		'share spent'       => array(array('code' => 'share_spent'), 'The Site keeper used its share of the day\'s tokens.', true),
		'allowance spent'   => array(array('code' => 'allowance_spent'), 'The assistant\'s allowance is used up, so the Site keeper starts no duty.', true),
		'allowance unread'  => array(array('code' => 'allowance_unread', 'from' => 'unread'), 'The assistant\'s allowance could not be read, so the Site keeper starts no duty.', true),
		'model stopped'     => array(array('code' => 'model_stopped'), 'The version of the Site keeper\'s assistant must not work unattended for now, so it starts no duty.', true),
		'test not passed'   => array(array('refusal' => 'No test.'), 'Its assistant has not passed its test, or its model changed since, so no duty starts.', false),
		'assistant lacks'   => array(array('lack' => 'Ada <b> cannot answer yet: It is paused.'), 'Ada <b> cannot answer yet: It is paused.', true),
		'lack before stop'  => array(array('lack' => 'It is paused.', 'code' => 'share_spent'), 'It is paused.', true),
		'lack before unfit' => array(array('lack' => 'It is paused.', 'refusal' => 'No test.'), 'It is paused.', false),
	);

	foreach ($cases as $name => $case) {
		$ran = dashboard_v2_keeper_test_run($case[0]);

		if ($ran === null) {
			return;
		}

		pg_assert_contains('<span class="pg-pill pg-tone-amber">Running</span>', $ran['html'], $name);
		pg_assert_contains('<p class="pg-dash-keeper-line">' . htmlspecialchars($case[1], ENT_QUOTES, 'UTF-8') . '</p>', $ran['html'], $name);
		pg_assert_same($case[2] ? 1 : 0, substr_count($ran['html'], '<p class="pg-dash-keeper-line">Next wake: at 1500</p>'), $name);
		pg_assert_same(array(0, 1), array(substr_count($ran['html'], 'run today'), substr_count($ran['html'], '<a ')), $name);
		pg_assert_same(false, in_array('figures 99 500 1001', $ran['asked'], true), $name . ': what is not said is not read');
	}

	// A figure kept from the day before is no reason, as on the keeper's screen.
	$kept = dashboard_v2_keeper_test_run(array('code' => 'allowance_unread'))['html'];
	pg_assert_contains('pg-tone-teal">Running</span>', $kept);
	pg_assert_contains('2 jobs run today', $kept);

	$paused = dashboard_v2_keeper_test_run(array('state' => 'paused', 'code' => 'share_spent', 'lack' => 'It is paused.'));
	pg_assert_contains('pg-tone-gray">Paused</span>', $paused['html']);
	pg_assert_same(false, strpos($paused['html'], 'It is paused.'));
	pg_assert_same(array(), array_values(array_intersect(array('lack ai', 'code 0 1000'), $paused['asked'])));
}

// Every form is one strip with the keeper's tile, its name and one button,
// which leads to the keeper's screen and changes nothing.
function test_dashboard_v2_keeper_strip_has_one_button()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
	$forms = array(
		'on'         => dashboard_v2_keeper_test_facts(),
		'paused'     => dashboard_v2_keeper_test_facts(array('on' => false)),
		'not set up' => null,
	);

	foreach ($forms as $name => $facts) {
		$html = pg_dashboard_v2_keeper_strip_markup($facts);
		pg_assert_same(array(1, 1, 1, 1, 0, 0), array(substr_count($html, 'class="pg-dash-keeper"'), substr_count($html, 'bi-house-check'), substr_count($html, 'id="pg_dash_keeper_name"'), substr_count($html, '<a '), substr_count($html, '<button'), substr_count($html, '<form')), $name);
		pg_assert_contains('id="pg_dash_keeper_open" href="site_keeper.php"', $html, $name);
	}
}

function test_dashboard_v2_keeper_strip_bar()
{
	$bar = function ($use) {
		return pg_dashboard_v2_keeper_strip_markup(dashboard_v2_keeper_test_facts(array(), $use));
	};

	pg_assert_contains('aria-valuenow="37"', $bar(array()));
	pg_assert_same(false, strpos($bar(array('used' => 530)), 'is-high'));
	pg_assert_contains('is-high', $bar(array('used' => 540)));
	pg_assert_contains('aria-valuenow="100"', $bar(array('used' => 900)), 'a job that ended over the day does not break the bar');
	pg_assert_contains('aria-valuenow="0"', $bar(array('day' => 0, 'used' => 0)));
}

function test_dashboard_v2_keeper_strip_line_counts()
{
	$line = function ($more) {
		return pg_dashboard_v2_keeper_today(dashboard_v2_keeper_test_facts($more));
	};

	pg_assert_same(lang('No job has run today'), $line(array('runs' => 0, 'changes' => 0)));
	pg_assert_same('1 job run today · 1 change made', $line(array('runs' => 1, 'changes' => 1)));
	// A job that began before midnight and changed something after it.
	pg_assert_same('0 jobs run today · 2 changes made', $line(array('runs' => 0, 'changes' => 2)));
}

// The strip closes the greeting card, once, and its file is loaded for an
// administrator alone.
function test_dashboard_v2_keeper_strip_closes_the_greeting_card()
{
	$source = pg_test_function_source('pg_dashboard_v2_greeting');
	pg_assert_same(1, substr_count($source, 'pg_dashboard_v2_keeper_strip('));
	pg_assert_same(1, preg_match('/if \(\(int\) \(\$user\[\'role\'\] \?\? 3\) === 0\) \{\s*require_once\(PG_FUNCTIONS_DIR \. \'\/includes\/dashboard\/v2\/keeper_strip\.php\'\);\s*\$output \.= pg_dashboard_v2_keeper_strip\(\$user, \$now\);\s*\}\s*return \'\s*<section class="card pg-dash-card pg-dash-greeting"[^>]*>\' \. \$output \. \'\s*<\/section>\';/', $source));
}
