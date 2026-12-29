<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The Site keeper's screen (site_keeper.php, includes/workspace/
 * site_keeper_screen.php, _setup.php, _ready.php): what it shows in each
 * state, the two steps' markup, the ready duties, and that "Continue" keeps
 * a proposal and allows nothing.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_screen.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_ready.php');
require_once(PG_FUNCTIONS_DIR . '/includes/panel/actions.php');
require_once(__DIR__ . '/helpers/php_run.php');

function site_keeper_screen_test_keeper($more = array())
{
	return $more + array('id' => 3, 'living' => true, 'state' => 'set_up', 'assistant' => 'ai', 'share' => 30, 'permission' => array());
}

// The keeper with a plan proposed, as the site keeps it.
function site_keeper_screen_test_proposed()
{
	$keeper = site_keeper_screen_test_keeper();
	$plan = ws_keeper_plan(array('v' => WS_KEEPER_PLAN_VERSION, 'assistant' => 'ai', 'duties' => array(array('key' => 'a1', 'text' => 'Look', 'can' => true))));
	$keeper['permission'] = array('v' => WS_KEEPER_PERMISSION_VERSION, 'rev' => 1) + ws_keeper_permission_propose($keeper, $plan, 1, 1000);

	return $keeper;
}

function test_site_keeper_screen_shows_one_sentence_before_a_keeper_can_be_had()
{
	$all = array('ready' => true, 'open' => true, 'offered' => true);

	foreach (array('', '1', '2', '3', 'x') as $step) {
		pg_assert_same('update', ws_keeper_screen_view(array('ready' => false) + $all, null, $step));
		pg_assert_same('closed', ws_keeper_screen_view(array('open' => false, 'offered' => false) + $all, site_keeper_screen_test_proposed(), $step), 'closed for a keeper that is there too');
		pg_assert_same('offer', ws_keeper_screen_view(array('offered' => false) + $all, null, $step));
	}
}

function test_site_keeper_screen_opens_the_step_that_can_be_drawn()
{
	$all = array('ready' => true, 'open' => true, 'offered' => true);
	$views = function ($keeper) use ($all) {
		return array_map(function ($step) use ($all, $keeper) {
			return ws_keeper_screen_view($all, $keeper, $step);
		}, array('', '1', '2', '3', '9'));
	};

	pg_assert_same(array('empty', '1', '1', '1', 'empty'), $views(null));
	pg_assert_same(array('empty', '1', '1', '1', 'empty'), $views(site_keeper_screen_test_keeper(array('living' => false, 'state' => 'ended'))), 'a removed keeper is none');
	pg_assert_same(array('2', '1', '2', '2', '2'), $views(site_keeper_screen_test_keeper()), 'no permission to draw without a proposal');
	pg_assert_same(array('3', '1', '2', '3', '3'), $views(site_keeper_screen_test_proposed()));

	$allowed = site_keeper_screen_test_proposed();
	$allowed['permission']['allowed'] = $allowed['permission']['proposed']['plan'];
	$allowed['permission']['proposed'] = null;
	pg_assert_same(array('allowed', '1', '2', 'allowed', 'allowed'), $views($allowed));
}

function test_site_keeper_screen_ready_duties_hold_a_time_and_no_right_of_their_own()
{
	$ready = ws_keeper_ready_duties();

	pg_assert_true(count($ready) >= 5);

	foreach ($ready as $key => $one) {
		pg_assert_same(array('icon', 'label', 'text'), array_keys($one), $key);
		pg_assert_same($key, ws_keeper_duty(array('ready' => $key))['ready'], $key . ' stays in a plan as it is');
		pg_assert_true(mb_strlen($one['text']) <= WS_KEEPER_DUTY_TEXT_MAX, $key);
		pg_assert_same(1, preg_match('/^(Every|When|Once a) /', $one['text']), $key . ' says first when it wakes');
	}

	// No event tells of a new comment, so a duty that waits for one never wakes.
	pg_assert_same(array('orders'), array_keys(array_filter($ready, function ($one) { return stripos($one['text'], 'when a new ') !== false; })), 'only a new order is an event of the site');

	foreach (array('watch_site', 'watch_security', 'forms') as $key) {
		pg_assert_contains('Change nothing.', $ready[$key]['text'], $key . ' only looks');
	}

	pg_assert_contains('Change no order.', $ready['orders']['text']);

	foreach (array('security alerts', 'firewall', 'refused sign-ins', 'file integrity check', 'software update') as $looked) {
		pg_assert_contains($looked, $ready['watch_security']['text'], 'what the security watch looks at');
	}
}

// A ready duty orders nothing the keeper would be refused at this stage.
function test_site_keeper_screen_ready_duties_only_propose_where_it_does_nothing_by_itself()
{
	$waits = ws_keeper_ready_duties(false);
	$alone = ws_keeper_ready_duties(true);

	pg_assert_same(array_keys($alone), array_keys($waits));
	pg_assert_same(array('orders', 'blog', 'mend_pages'), array_keys(array_filter($waits, function ($one, $key) use ($alone) { return $one !== $alone[$key]; }, ARRAY_FILTER_USE_BOTH)));
	pg_assert_same(WS_SITE_KEEPER_ALONE ? $alone : $waits, ws_keeper_ready_duties());

	foreach (array('orders' => 'Hand over', 'blog' => 'Publish it', 'mend_pages' => "change the page's design") as $key => $order) {
		pg_assert_contains($order, $alone[$key]['text']);
		pg_assert_same(false, strpos($waits[$key]['text'], $order), $key);
	}

	foreach ($waits as $key => $one) {
		pg_assert_true(mb_strlen($one['text']) <= WS_KEEPER_DUTY_TEXT_MAX, $key);
		pg_assert_same(1, preg_match('/^(Every|When|Once a) /', $one['text']), $key);
	}
}

function site_keeper_screen_test_assistants()
{
	return array(
		array('key' => 'ai', 'name' => 'Pinegrap AI', 'avatar' => '', 'line' => 'Own', 'passed' => false, 'refused' => '', 'test' => null, 'settings' => ''),
		array('key' => 'model:4', 'name' => '<b>Writer</b>', 'avatar' => 'a"b.png', 'line' => '', 'passed' => true, 'refused' => '', 'test' => null, 'settings' => ''),
		array('key' => 'claude', 'name' => 'Claude', 'avatar' => '', 'line' => '', 'passed' => false, 'refused' => 'Not yet', 'test' => null, 'settings' => ''),
		array('key' => 'model:6', 'name' => 'No key', 'avatar' => '', 'line' => '', 'passed' => false, 'refused' => 'Its key is missing', 'test' => null, 'settings' => 'welcome.php#settings/x'),
	);
}

function test_site_keeper_screen_offers_only_an_assistant_that_can_be_the_keeper()
{
	$html = ws_keeper_setup_assistants_html(site_keeper_screen_test_assistants(), 'model:4');

	preg_match_all('/<input class="radio"[^>]*value="([^"]*)"([^>]*)>/', $html, $radios, PREG_SET_ORDER);
	pg_assert_same(array(array('ai', ''), array('model:4', ' checked')), array_map(function ($one) {
		return array($one[1], $one[2]);
	}, $radios));
	pg_assert_contains('&lt;b&gt;Writer&lt;/b&gt;', $html);
	pg_assert_contains('src="a&quot;b.png"', $html);
	pg_assert_contains('Not yet', $html);
	pg_assert_same(array(1, 1), array(substr_count($html, h(lang('Test passed'))), substr_count($html, h(lang('No test yet')))), 'each card tells the state of its test');
	pg_assert_contains('href="welcome.php#settings/x"', $html);

	// One that cannot be chosen any more is not kept chosen.
	pg_assert_contains('value="ai" checked', ws_keeper_setup_assistants_html(site_keeper_screen_test_assistants(), 'claude'));

	$none = ws_keeper_setup_assistants_html(array_slice(site_keeper_screen_test_assistants(), 2, 1), '');
	pg_assert_same(false, strpos($none, 'type="radio"'));
	pg_assert_contains('settings_workspace_assistants.php', $none, 'and says where assistants are set up');
}

// Pinegrap AI before its test: what a run spends is told in its row, before
// the button that starts it, and the button opens its card.
function test_site_keeper_screen_tests_pinegrap_ai_from_its_row()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/model_test_run.php');
	$row = array('test' => ws_model_test_house(), 'refused' => 'Not passed', 'cost' => ws_model_test_house_cost()) + site_keeper_screen_test_assistants()[0];
	$html = ws_keeper_setup_assistants_html(array($row), 'ai');

	pg_assert_same(false, strpos($html, 'type="radio"'), 'it cannot be chosen');
	pg_assert_true(strpos($html, h(ws_model_test_house_cost())) < strpos($html, 'data-ws-keeper-test="0"'));
	pg_assert_contains('aria-controls="ws-keeper-test-0"', $html);
	pg_assert_contains('id="ws-keeper-test-0"', $html);
	pg_assert_contains('data-ws-model-test="0"', $html);

	// One that is switched off has no test to run.
	$off = ws_keeper_setup_assistants_html(array(array('test' => null) + $row), 'ai');
	pg_assert_same(false, strpos($off, 'data-ws-keeper-test'));
	pg_assert_same(false, strpos($off, h(ws_model_test_house_cost())));
}

function test_site_keeper_screen_fills_the_duties_from_the_plan()
{
	$html = ws_keeper_setup_duties_html(ws_keeper_ready_duties(), array(
		array('key' => 'a1', 'ready' => 'orders', 'text' => 'Mine </textarea><script>'),
		array('key' => 'b2', 'ready' => '', 'text' => 'Own'),
	), null);

	pg_assert_contains('data-key="a1" data-ready="orders"', $html);
	pg_assert_contains('Mine &lt;/textarea&gt;&lt;script&gt;', $html);
	pg_assert_same(1, substr_count($html, 'aria-pressed="true"'), 'the ready duty it came from is marked');
	pg_assert_same(3, substr_count($html, '<textarea'), 'two and the blank one');
	pg_assert_same(3, substr_count($html, 'maxlength="' . WS_KEEPER_DUTY_TEXT_MAX . '"'));

	preg_match_all('/ id="([^"]+)"/', $html, $ids);
	pg_assert_same(count($ids[1]), count(array_unique($ids[1])));

	foreach ($ids[1] as $id) {
		pg_assert_contains('for="' . $id . '"', $html, 'each field has its label');
	}
}

// Said once, before a duty that writes is chosen, and only where it is so.
function test_site_keeper_screen_says_that_the_server_draws_no_covers()
{
	$said = array('engine' => 'This server draws no covers: a post is made without one.', 'check' => 'This server draws no covers: a post is made without one.',
		'paused' => 'This server has paused drawing and tries again by itself within a day. Until then a post is made without a cover.');

	foreach ($said as $cause => $words) {
		pg_assert_same(1, substr_count(ws_keeper_setup_duties_html(ws_keeper_ready_duties(), array(), null, '', '', '', $cause), h(lang($words))), $cause);
	}

	pg_assert_same(false, strpos(ws_keeper_setup_duties_html(ws_keeper_ready_duties(), array(), null), h(lang($said['engine']))));
	pg_assert_contains('ws_assist_making_cause(pg_image_draw_can())', (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_setup.php'));
}

function test_site_keeper_screen_lists_the_addresses_of_the_news()
{
	$html = ws_keeper_setup_duties_html(ws_keeper_ready_duties(), array(
		array('key' => 'a1', 'ready' => 'news', 'text' => 'Mine', 'sources' => array('https://paper.example/news', 'https://notes.example/"feed'), 'pictures' => array('https://paper.example/news')),
		array('key' => 'b2', 'ready' => 'blog', 'text' => 'Own'),
	), null);

	pg_assert_same(3, substr_count($html, 'data-ws-keeper-source>'), 'two rows and the blank one');
	pg_assert_same(2, substr_count($html, 'data-ws-keeper-sources '), 'only the duty that follows them, and the blank part');
	pg_assert_contains('value="https://notes.example/&quot;feed"', $html);
	preg_match_all('/ id="[^"]+-pictures"( checked)?>/', $html, $ticks);
	pg_assert_same(array(' checked', '', ''), $ticks[1], 'a tick is off unless a person set it');
	preg_match_all('/ id="([^"]+)"/', $html, $ids);
	pg_assert_same(count($ids[1]), count(array_unique($ids[1])));

	foreach ($ids[1] as $id) {
		pg_assert_contains('for="' . $id . '"', $html, 'each field has its label');
	}

	pg_assert_contains('I read it and publish it myself', ws_keeper_ready_duties()['news']['text'], 'the text says what happens to an article');
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_outside.php');
	pg_assert_true(in_array('news', ws_keeper_outside_ready_not(array('order', 'form', 'page', 'product')), true), 'an application agent has no reading call');
}

// The watch duties read with one application, which is made without the
// permissions some of their kinds ask.
function test_site_keeper_screen_names_what_a_watch_duty_may_not_read()
{
	$groups = array('system' => array('label' => 'System', 'read' => 'system:read', 'write' => ''), 'site_log' => array('label' => 'Site Log', 'read' => 'site_log:read', 'write' => ''),
		'seo' => array('label' => 'SEO', 'read' => 'seo:read', 'write' => 'seo:write'));
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/watch_reads.php');
	$labels = ws_watch_labels();
	$kinds = array_keys(ws_watch_kinds());

	foreach (ws_keeper_ready_watches() as $key => $reads) {
		pg_assert_true(isset(ws_keeper_ready_duties()[$key]), $key);
		pg_assert_same(array(), array_diff($reads, $kinds), $key);
	}

	pg_assert_same(array(), ws_keeper_ready_lacking(array('system:read', 'site_log:read', 'seo:read'), $groups));
	pg_assert_same(array('watch_security' => array('reads' => array($labels['sign_in_counts']), 'permissions' => array(lang('Site Log')), 'scopes' => array('site_log:read'))), ws_keeper_ready_lacking(array('system:read', 'seo:read'), $groups));

	$lacking = ws_keeper_ready_lacking(array('seo:read'), $groups);
	pg_assert_same(array(lang('System')), $lacking['watch_site']['permissions'], 'each permission once');
	pg_assert_same(false, in_array($labels['missing_pages'], $lacking['watch_site']['reads'], true));
	pg_assert_same(array(lang('System'), lang('Site Log')), $lacking['watch_security']['permissions']);

	pg_assert_same(array('system:read', 'seo:read'), ws_keeper_ready_scopes('watch_site'));
	pg_assert_same(array('system:read', 'site_log:read'), ws_keeper_ready_scopes('watch_security'));
	pg_assert_same(array(), ws_keeper_ready_scopes('orders'));

	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_lacking.php');
	$app = array('id' => 4, 'name' => '<b>App</b>', 'assistants' => array('model:2', 'model:3'), 'lacking' => $lacking, 'may' => array('watch_site' => true, 'watch_security' => false));
	$html = ws_keeper_lacking_html(array($app));
	pg_assert_contains('&lt;b&gt;App&lt;/b&gt;', $html);
	pg_assert_same(false, strpos($html, '<b>App'));
	pg_assert_contains('href="api_settings.php"', $html);
	pg_assert_same(array(1, 1), array(substr_count($html, 'data-ws-keeper-lacks="watch_site"'), substr_count($html, 'data-ws-keeper-lacks="watch_security"')));
	pg_assert_same(2, substr_count($html, 'data-assistants="model:2 model:3" hidden'), 'said for the assistants of this application alone');
	pg_assert_same(1, substr_count($html, 'data-ws-keeper-give='), 'no button for who may not give it');
	pg_assert_contains('data-ws-keeper-give="watch_site" data-assistant="model:2" data-app="4"', $html);
	pg_assert_same(1, substr_count($html, lang('An administrator gives this permission in Application Access.')));
	pg_assert_same(1, substr_count(ws_keeper_lacking_html(array($app), array('watch_site')), ' hidden>'));
	pg_assert_same('', ws_keeper_lacking_html(array()));
}

function test_site_keeper_screen_actions_take_the_token()
{
	foreach (ws_keeper_screen_actions() as $action) {
		$row = pg_panel_action($action);
		pg_assert_same(array('workspace.php', 'pg_panel_ws', true), array($row['file'] ?? '', $row['handler'] ?? '', $row['token'] ?? false), $action);
	}

	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/site_keeper.php');
	pg_assert_true(strpos($source, 'ws_site_keeper_may($viewer)') < strpos($source, 'pg_page_shell('), 'nobody but an administrator is shown the screen');
}

// The real "Continue" over stand-ins of the functions it asks: what is
// called, in its order.
function test_site_keeper_screen_continue_keeps_a_proposal_and_allows_nothing()
{
	$ran = pg_test_php_run('define("PG_FUNCTIONS_DIR", $pg_dir); $calls = array();' . "\n" . <<<'PHP'
function lang($text) { return $text; }
function say($name, $what = '') { $GLOBALS['calls'][] = trim($name . ' ' . $what); }
function ws_action_ok($data) { return array('ok' => $data); }
function ws_action_error($message) { return array('error' => $message); }
function ws_site_keeper_assistant_refusal($key) { return ($key === 'ai') ? '' : 'no'; }
function ws_keeper_quiet_save($viewer, $start, $end) { say('quiet', $start . '-' . $end); return array('ok' => $start !== 'x', 'error' => 'time'); }
function ws_site_keeper() { return $GLOBALS['keeper']; }
function ws_keeper_permission($keeper) { return $GLOBALS['permission']; }
function ws_keeper_allowance($keeper, $now) { return array('day' => $keeper['share'] * 10); }
function ws_keeper_ask($viewer, $assistant, $duties, $to, $share, $channel, $allowed) { say('ask', implode(',', $to) . ' ' . $channel . ' ' . $share); return array('ok' => $duties !== array(), 'error' => 'empty', 'plan' => array('p')); }
function ws_site_keeper_create($viewer, $assistant, $now) { say('create', $assistant); return array('ok' => true, 'error' => ''); }
function ws_keeper_propose($viewer, $plan, $now) { say('propose'); return array('ok' => true, 'error' => ''); }
PHP
	. "\n" . preg_replace('/^<\?php|^\s*require_once\([^;]*\);$/m', '', (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_screen.php')) . "\n" . <<<'PHP'
$none = array('proposed' => null, 'allowed' => null);
$run = function ($request, $kept, $there) {
	$GLOBALS['calls'] = array(); $GLOBALS['permission'] = $kept; $GLOBALS['keeper'] = $there ? array('living' => true, 'share' => 50) : null;
	return array(ws_keeper_screen_ask(array('id' => 1), 'me@example.test', $request, 1000), $GLOBALS['calls']);
};
$good = array('assistant' => 'ai', 'duties' => array('d'), 'quiet_start' => '22:00', 'quiet_end' => '08:00');
echo json_encode(array(
	'refused' => $run(array('assistant' => 'model:9') + $good, $none, false),
	'shape'   => $run(array('assistant' => array('ai')) + $good, $none, false),
	'time'    => $run(array('quiet_start' => 'x') + $good, $none, false),
	'empty'   => $run(array('duties' => array()) + $good, $none, false),
	'unsent'  => $run(array('assistant' => 'ai', 'duties' => array('d')), $none, false),
	'first'   => $run($good, $none, false),
	'again'   => $run($good, array('proposed' => array('plan' => array('report_to' => array('a@example.test'), 'report_channel' => 7))) + $none, true),
));
PHP
	);

	if ($ran === null) {
		return;
	}

	pg_assert_false(isset($ran['error']), substr((string) ($ran['error'] ?? ''), 0, 600));
	pg_assert_same(array(array('error' => 'no'), array()), $ran['refused'], 'an untested assistant is asked nothing');
	pg_assert_same(array(array('error' => 'no'), array()), $ran['shape']);
	pg_assert_same(array(array('error' => 'time'), array('quiet x-08:00')), $ran['time']);
	pg_assert_same(array(array('error' => 'empty'), array('quiet 22:00-08:00', 'ask me@example.test 0 300')), $ran['empty'], 'no record is made for a plan that did not come');
	pg_assert_same(array('ask me@example.test 0 300', 'create ai', 'propose'), $ran['unsent'][1], 'quiet hours that are not sent stay as they are');
	pg_assert_same(array(array('ok' => array('url' => 'site_keeper.php?step=3')), array('quiet 22:00-08:00', 'ask me@example.test 0 300', 'create ai', 'propose')), $ran['first']);
	pg_assert_same(array('quiet 22:00-08:00', 'ask a@example.test 7 500', 'propose'), $ran['again'][1], 'the addresses and the channel it had stay');
}

// "Follow the news" ends as the person picks: proposed, or published by it.
function test_site_keeper_screen_the_news_ends_as_the_person_picks()
{
	$ends = ws_keeper_ready_endings();
	$text = ws_keeper_ready_duties()['news']['text'];

	pg_assert_same('ask', ws_keeper_ready_ending($text), 'a person publishes unless they pick otherwise');
	pg_assert_same('alone', ws_keeper_ready_ending(str_replace($ends['ask']['text'], $ends['alone']['text'], $text)));
	pg_assert_same(array('', ''), array(ws_keeper_ready_ending('Mine.'), ws_keeper_ready_ending($ends['ask']['text'] . ' ' . $ends['alone']['text'])));
	pg_assert_same(ws_keeper_after_web_apart(array('ready' => 'news')), ws_keeper_setup_ending_html($text, 'x') !== '', 'no choice where the right cannot be given');
	pg_assert_contains('data-ws-keeper-ending', pg_test_function_source('ws_keeper_setup_ending_html'));
	pg_assert_contains('[data-ws-keeper-ending] input', (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/site_keeper.js'));
}
