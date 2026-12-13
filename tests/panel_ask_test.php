<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for asking an assistant from the panel: the chat module
 * assets/js/pg_ask_talk.js and the top bar's drawer assets/js/pg_ask_drawer.js
 * in their bundle pg_ask.min.js, loaded by the dashboard before
 * pg_dash.min.js and by the top bar wherever its button is drawn; the
 * functions of includes/fn/panel_ask.php; the button, the drawer and the
 * api.php action ask_assistant_open.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/panel_ask.php');
require_once(PG_FUNCTIONS_DIR . '/includes/panel/actions.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/refs.php');

function test_panel_ask_bundles()
{
	$bundles = pg_js_bundles();

	pg_assert_same(array('assets/js/pg_ask_talk.js', 'assets/js/pg_ask_drawer.js'), $bundles['assets/js/pg_ask.min.js'] ?? null, 'the chat module and the drawer are a bundle of their own, the module first');
	pg_assert_false(in_array('assets/js/pg_ask_talk.js', $bundles['assets/js/pg_dash.min.js'], true), 'the dashboard bundle does not carry it twice');
	pg_assert_true(in_array('assets/js/pg_dash_cards_assistant.js', $bundles['assets/js/pg_dash.min.js'], true), 'the card stays in the dashboard bundle');

	$page = file_get_contents(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/page.php');
	pg_assert_contains("pg_js_bundle_tags_once('assets/js/pg_ask.min.js') . pg_js_bundle_tags('assets/js/pg_dash.min.js')", $page, 'the dashboard loads the chat module first, unless the top bar already did');
}

function test_panel_ask_module_stands_alone()
{
	$source = file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_ask_talk.js');

	pg_assert_same(0, preg_match('/\bpgDash\b/', $source), 'the chat module runs on a screen without the dashboard');
	pg_assert_contains('window.pgAskTalk = {', $source, 'it publishes window.pgAskTalk');

	foreach (array('pg-dash-ai-talk', 'pg-dash-ai-talk-head', 'pg-dash-ai-chat-form', 'pg-dash-ai-status', 'pg-dash-ai-new', 'pg_dash_ai_chat') as $name) {
		pg_assert_same(1, preg_match('/[" ]' . preg_quote($name, '/') . '[" ]/', $source), $name . ' keeps its name');
	}

	// The card's ids are the default prefix; the drawer gives its own.
	pg_assert_contains('var ids = opts.id || "pg_dash_ai_chat";', $source, 'the card keeps #pg_dash_ai_chat');
	pg_assert_contains('title.id = ids + "_title";', $source, 'and #pg_dash_ai_chat_title');

	$card = file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_dash_cards_assistant.js');
	pg_assert_same(0, preg_match('/function (chat|send|box|talkPack|storeRead)\(/', $card), 'the card holds no second copy of the chat');
}

function test_panel_ask_functions_moved()
{
	foreach (array('pg_dashboard_v2_ai_channels', 'pg_dashboard_v2_ai_chat_max', 'pg_dashboard_v2_ai_chat_options',
		'pg_dashboard_v2_ai_chat', 'pg_dashboard_v2_ai_chat_store', 'pg_dashboard_v2_ai_chat_askable') as $name) {
		$function = new ReflectionFunction($name);
		pg_assert_same('panel_ask.php', basename($function->getFileName()), $name . ' lives in the module');
	}

	// The kept talk survives the move: the same key for the same site and person.
	pg_assert_same('pg_dash_ai_chat_' . substr(sha1('/|7'), 0, 16), pg_dashboard_v2_ai_chat_store('/', 7), 'the browser key is unchanged');
}

function test_panel_ask_shown_when_an_assistant_is_on()
{
	$member = array('member' => true);
	$ai = array('ws_ai_enabled' => '1', 'ws_ai_app_id' => '4');
	$claude = array('ws_claude_enabled' => 1, 'ws_claude_app_id' => 9);

	pg_assert_true(pg_panel_ask_shown($member, $ai, false), 'Pinegrap AI on');
	pg_assert_true(pg_panel_ask_shown($member, $claude, false), 'Claude on');
	pg_assert_true(pg_panel_ask_shown($member, array(), true), 'a registered agent');
	pg_assert_false(pg_panel_ask_shown($member, array('ws_ai_enabled' => 1, 'ws_ai_app_id' => 0, 'ws_claude_enabled' => 0, 'ws_claude_app_id' => 3), false), 'on without its application, or an application switched off');
	pg_assert_false(pg_panel_ask_shown($member, null, false), 'no assistant');
	pg_assert_false(pg_panel_ask_shown(array('member' => false), $ai, true), 'not a member of the team');
	pg_assert_false(pg_panel_ask_shown(null, $ai, true), 'no Workspace');
}

function test_panel_ask_header_draws_it()
{
	$source = file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/output.php');

	// Not in the toolbar over a site page nor in the Page Design Studio,
	// whose bar stands in the menu's drawer.
	pg_assert_contains("if ((\$toolbar != true) && !\$bar_in_drawer && \$output_workspace_rights && !empty(\$output_workspace_rights['member'])) {", $source, 'the gate of the button');
	pg_assert_contains("pg_panel_ask_shown(\$output_workspace_rights, \$output_ask_config, false)\n            || pg_panel_ask_agents();", $source, 'the config row first, the agents only when it says no');

	// Just before the bell in the bar; never in the drawer's tools.
	pg_assert_contains("' . \$output_ask_button . '\n                ' . \$output_bell_button . '", $source, 'the button before the bell');
	pg_assert_same(1, substr_count($source, '$output_ask_button . '), 'drawn in the bar only');
	pg_assert_false(strpos($source, "'tools' => array(\$output_search_button, \$output_quick_note, \$output_help_button, \$output_settings_button, \$output_bell_button),") === false, 'the menu drawer\'s tools are unchanged');

	// The drawer with the bell's, after the header, not inside .navbar.
	pg_assert_contains("' . \$output_bell_drawer . \$output_software_sidebar . \$output_settings_modal . \$output_ask_drawer . '", $source, 'the drawer beside the bell\'s');
	pg_assert_contains("\$output_ask_script = pg_js_bundle_tags_once('assets/js/pg_ask.min.js');", $source, 'the bundle once, deferred');
	pg_assert_contains("'ask' => \$output_ask_shown,", $source, 'the account menu is told');
}

function test_panel_ask_button_markup()
{
	$button = pg_panel_ask_button();

	pg_assert_contains('<ul class="navbar-nav pg-ask-nav">', $button, 'its list carries the class the phone rule hides');
	pg_assert_contains('<button type="button" id="ask_toggle" class="nav-link nav-link-sm no-popover" data-bs-toggle="drawer" data-bs-target="#ask_assistant"', $button, 'it opens the drawer');
	pg_assert_contains('<span class="bi bi-stars" aria-hidden="true"></span>', $button, 'the Assistant card\'s icon');
	pg_assert_contains('<span class="visually-hidden">Ask the assistant</span>', $button, 'a hidden label');
	pg_assert_contains('title="Ask the assistant"', $button, 'a title');

	$row = pg_panel_ask_menu_row();

	pg_assert_contains('<li class="sm:d-none pg-ask-menu-row">', $row, 'the account menu\'s item shows below 576 px only');
	pg_assert_contains('data-pg-ask-open', $row, 'the drawer script answers it');
	pg_assert_contains('Ask the assistant', $row, 'its label');
}

function test_panel_ask_drawer_markup()
{
	$drawer = pg_panel_ask_drawer();

	pg_assert_contains('<dialog class="drawer drawer-end pg-ask-drawer pg-print-none" id="ask_assistant" aria-labelledby="pg_ask_title"', $drawer, 'a drawer at the right edge, not printed');
	pg_assert_contains('<h2 class="drawer-title pg-title-section" id="pg_ask_title">Ask the assistant</h2>', $drawer, 'the title');
	pg_assert_contains('<span class="pg-ask-tools"></span>', $drawer, 'the place of "New chat"');
	pg_assert_contains('class="pg-icon-button pg-ask-close no-popover" data-bs-dismiss="drawer" aria-label="Close"', $drawer, 'the Close icon button');
	pg_assert_contains('<p class="pg-text-meta pg-ask-loading" role="status"><span class="spinner-border spinner-border-sm" aria-hidden="true"></span><span>Loading...</span></p>', $drawer, 'the reading line until the action answers');
	pg_assert_contains('<div class="drawer-footer pg-ask-foot" hidden></div>', $drawer, 'the foot waits for the field');
	pg_assert_false(strpos($drawer, 'data-bs-backdrop') !== false || strpos($drawer, 'data-bs-keyboard') !== false, 'Escape and a click outside close it');
}

function test_panel_ask_action_gate()
{
	$actions = pg_panel_actions();
	$row = $actions['ask_assistant_open'] ?? null;

	pg_assert_true(is_array($row), 'api.php answers ask_assistant_open');
	pg_assert_same(array('dashboard.php', 'pg_panel_ask_assistant_open', true, true, false), array($row['file'], $row['handler'], $row['exempt'], $row['token'], $row['write']), 'every role past the general gate, the token checked, nothing written');

	if (!defined('PG_PANEL_ACTIONS')) {
		define('PG_PANEL_ACTIONS', true);
	}
	require_once(PG_FUNCTIONS_DIR . '/includes/panel/' . $row['file']);
	$handler = new ReflectionFunction('pg_panel_ask_assistant_open');
	$lines = file($handler->getFileName());
	$body = implode('', array_slice($lines, $handler->getStartLine() - 1, $handler->getEndLine() - $handler->getStartLine() + 1));

	pg_assert_true(strpos($body, 'respond(panel_login_refusal());') < strpos($body, 'validate_token();'), 'the session, then the token');
	pg_assert_true(strpos($body, 'validate_token();') < strpos($body, 'pg_panel_ask_open($user, '), 'the token before anything is read');

	$open = new ReflectionFunction('pg_panel_ask_open');
	$lines = file($open->getFileName());
	$body = implode('', array_slice($lines, $open->getStartLine() - 1, $open->getEndLine() - $open->getStartLine() + 1));

	pg_assert_contains("if (pg_dashboard_workspace_rights(\$user) === null) {\n        return array('status' => 'error'", $body, 'the Assistant card\'s gate');
	pg_assert_contains('pg_dashboard_v2_ai_chat(', $body, 'what the card gets');
}

function test_panel_ask_bundle_tags_once()
{
	$first = pg_js_bundle_tags_once('assets/js/pg_ask.min.js');

	pg_assert_contains('pg_ask', $first, 'the first call prints the bundle');
	pg_assert_contains(' defer>', $first, 'deferred');
	pg_assert_same('', pg_js_bundle_tags_once('assets/js/pg_ask.min.js'), 'a second call prints nothing');
}

function test_panel_ask_drawer_script()
{
	$drawer = file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_ask_drawer.js');
	$talk = file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_ask_talk.js');

	// Asked on the first show only; polled only while open.
	pg_assert_contains('pgAskTalk.send(opening()).done(', $drawer, 'one action');
	pg_assert_contains('var request = {action: "ask_assistant_open"};', $drawer, 'ask_assistant_open');
	pg_assert_contains('if (state === null || state === "failed") {', $drawer, 'only before it is drawn');
	pg_assert_contains("pgUI.drawer.on(drawer, \"hidden\", function () {\n            if (talk) {\n                talk.pause();", $drawer, 'closing stops the timer');
	pg_assert_contains("} else if (talk) {\n                talk.resume();", $drawer, 'opening reads the talk again');
	pg_assert_contains('pgUI.drawer.on(drawer, "shown", focusField);', $drawer, 'shown puts the focus in the field');
	pg_assert_contains('back.focus();', $drawer, 'closing gives the focus back');
	pg_assert_contains('{id: "pg_ask_chat", head: tools, foot: foot, lines: LINES, look: true}', $drawer, 'its own ids, head, foot and look');
	pg_assert_contains('var LINES = 20;', $drawer, 'the last 20 lines');

	pg_assert_contains("if (!live) {\n                return;\n            }", $talk, 'a paused box polls nothing');
	pg_assert_contains('if ((talk === asked) && !timer && live) {', $talk, 'nor sets its timer again');
}

/**
 * The record kinds of ws_ref_types() no panel screen names, each with why.
 */
function panel_ask_test_kinds_left_out()
{
	return array(
		'file'    => 'no screen of its own in the panel',
		'task'    => 'a kind of the Workspace, asked in the Workspace',
		'plan'    => 'a kind of the Workspace, asked in the Workspace',
		'channel' => 'a kind of the Workspace, asked in the Workspace',
	);
}

// A Workspace member holding every right a tag asks.
function panel_ask_test_viewer($rights = true)
{
	$viewer = array('id' => 1, 'role' => 3, 'member' => true);

	foreach (array('ecommerce', 'contacts', 'users', 'erp', 'erp_cash', 'forms', 'calendars') as $right) {
		$viewer[$right] = $rights;
	}

	return $viewer;
}

function test_panel_ask_every_record_kind_is_named_or_left_out()
{
	$kinds = pg_panel_ask_kinds();
	$out = panel_ask_test_kinds_left_out();

	foreach (ws_ref_types(panel_ask_test_viewer()) as $kind => $type) {
		pg_assert_true(isset($kinds[$kind]) !== isset($out[$kind]), $kind . ': named by a screen (pg_panel_ask_kinds()) or left out with its reason (panel_ask_test_kinds_left_out()), not both');

		if (isset($kinds[$kind])) {
			pg_assert_true(!empty($type['record']), $kind . ': a screen names a record kind only');
		}
	}

	foreach ($kinds as $kind => $screen) {
		pg_assert_true(isset(ws_ref_types(panel_ask_test_viewer())[$kind]), $kind . ' is a kind of ws_ref_types()');

		$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $screen);
		$call = strpos($source, "pg_panel_ask_subject('" . $kind . "', ");
		$shell = ($call === false) ? false : strpos($source, 'pg_page_shell(', $call);

		pg_assert_true($call !== false, $screen . ' names its ' . $kind);
		pg_assert_true($call === false || strpos($source, "require_once(PG_FUNCTIONS_DIR . '/includes/fn/panel_ask.php');") < $call, $screen . ' loads the module first');
		pg_assert_true(($shell !== false) || ($screen === 'edit_product.php' && strpos($source, 'pg_pb_render_product_screen(', $call) !== false), $screen . ' names it before the header is printed');
	}

	pg_assert_same(false, strpos((string) file_get_contents(PG_FUNCTIONS_DIR . '/add_product.php'), 'pg_panel_ask_subject('), 'a new product names nothing');
}

function test_panel_ask_subject_pair()
{
	pg_assert_same(array('kind' => 'order', 'id' => 1042), pg_panel_ask_subject_of('order', '1042'), 'a record kind and its id');
	pg_assert_same(null, pg_panel_ask_subject_of('product', 0), 'a record not yet saved names nothing');
	pg_assert_same(null, pg_panel_ask_subject_of('product', ''), 'nor an empty id');
	pg_assert_same(null, pg_panel_ask_subject_of('order', '12abc'), 'nor a mangled one');
	pg_assert_same(null, pg_panel_ask_subject_of('order', array(5)), 'nor a list');
	pg_assert_same(null, pg_panel_ask_subject_of('task', 5), 'a Workspace kind is asked in the Workspace');
	pg_assert_same(null, pg_panel_ask_subject_of('file', 5), 'a file has no screen');
	pg_assert_same(null, pg_panel_ask_subject_of(array('order'), 5), 'nor a kind sent as a list');

	pg_panel_ask_subject('product', 0);
	pg_assert_same(false, strpos(pg_panel_ask_button(), 'data-pg-ask-'), 'a new record\'s screen puts nothing on the button');

	pg_panel_ask_subject('order', 1042);
	pg_assert_contains('aria-haspopup="dialog" data-pg-ask-kind="order" data-pg-ask-id="1042">', pg_panel_ask_button(), 'the pair on the button, nothing else');

	pg_panel_ask_subject('task', 3);
	pg_assert_same(null, pg_panel_ask_subject_pair(), 'another kind names nothing');
	pg_assert_same('', pg_panel_ask_subject_attributes(null), 'and adds no attribute');
}

function test_panel_ask_about_only_what_the_person_may_open()
{
	$resolved = array('order:1042' => array('type' => 'order', 'id' => 1042, 'label' => 'Order #1042', 'known' => true, 'icon' => 'bi-bag-check'));
	$about = pg_panel_ask_about(ws_ref_types(panel_ask_test_viewer()), 'order', 1042, $resolved);

	pg_assert_same('<#order:1042>', $about['tag'] ?? null, 'the tag is what a line carries');
	pg_assert_same('About: Order #1042', $about['text'] ?? null, 'the chip\'s text');
	pg_assert_same('bi-bag-check', $about['icon'] ?? null, 'the kind\'s icon');
	pg_assert_same('Remove', $about['remove'] ?? null, 'its close button');
	pg_assert_same('The assistant reads what is saved, not what you are typing.', $about['note'] ?? null, 'the quiet line');
	$keys = array_keys((array) $about);
	sort($keys);
	pg_assert_same(array('icon', 'id', 'kind', 'label', 'note', 'remove', 'tag', 'text'), $keys, 'nothing of the record but its label');

	// View Order opened by a person without the store's right: no order tag
	// is theirs, so no chip and no tag, whatever the screen named.
	pg_assert_same(null, pg_panel_ask_about(ws_ref_types(panel_ask_test_viewer(false)), 'order', 1042, $resolved), 'no store right, no chip');
	pg_assert_same(null, pg_panel_ask_about(ws_ref_types(panel_ask_test_viewer()), 'order', 1042, array('order:1042' => array('label' => 'Order', 'known' => false))), 'a record they may not open');
	pg_assert_same(null, pg_panel_ask_about(ws_ref_types(panel_ask_test_viewer()), 'order', 1042, array('order:1042' => array('label' => 'Order #1042', 'known' => true, 'gone' => true))), 'a deleted record');
	pg_assert_same(null, pg_panel_ask_about(ws_ref_types(panel_ask_test_viewer()), 'order', 1042, array()), 'a record not resolved');
	pg_assert_same(null, pg_panel_ask_about(ws_ref_types(panel_ask_test_viewer()), 'order', 0, $resolved), 'a new record');

	$open = new ReflectionFunction('pg_panel_ask_open');
	$lines = file($open->getFileName());
	$body = implode('', array_slice($lines, $open->getStartLine() - 1, $open->getEndLine() - $open->getStartLine() + 1));

	pg_assert_contains('ws_refs_resolve($viewer, array(array(\'sigil\' => \'#\', \'type\' => $pair[\'kind\'], \'id\' => $pair[\'id\'])))', $body, 'resolved for the asker, with their rights');
	pg_assert_contains('isset($types[$pair[\'kind\']])', $body, 'only a kind the asker may tag is resolved');
}

function test_panel_ask_only_the_tag_leaves_the_screen()
{
	// The action reads the kind and the id of the request, nothing else.
	if (!defined('PG_PANEL_ACTIONS')) {
		define('PG_PANEL_ACTIONS', true);
	}
	require_once(PG_FUNCTIONS_DIR . '/includes/panel/dashboard.php');

	foreach (array('pg_panel_ask_assistant_open', 'pg_panel_ask_open', 'pg_panel_ask_about') as $name) {
		$function = new ReflectionFunction($name);
		$lines = file($function->getFileName());
		$body = implode('', array_slice($lines, $function->getStartLine() - 1, $function->getEndLine() - $function->getStartLine() + 1));

		preg_match_all('/\$request\[\'([a-z_]+)\'\]/', $body, $keys);
		pg_assert_same(array(), array_values(array_diff(array_unique($keys[1]), array('kind', 'id'))), $name . ' reads only the kind and the id of the request');
		pg_assert_same(0, preg_match('/\$_(GET|POST|REQUEST|SERVER|COOKIE)\b/', $body), $name . ' reads nothing else of the request');
	}

	// The drawer script sends the button's two attributes and nothing of the
	// screen: no field, no form, no address, no markup.
	$drawer = file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_ask_drawer.js');

	preg_match_all('/request\.([a-z_]+) =/', $drawer, $keys);
	pg_assert_same(array('kind', 'id'), array_values(array_unique($keys[1])), 'the request carries the kind and the id');
	pg_assert_same(0, preg_match('/\.value\b|FormData|serialize|document\.forms|location\.|innerHTML|outerHTML|innerText|querySelectorAll/', $drawer), 'the drawer script reads no field, form, address or markup of the screen');

	// The talk sends the person's words and, while the chip shows, the tag.
	$talk = file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_ask_talk.js');

	pg_assert_contains('body: option.prefix + (carry ? subject.tag + " " : "") + text}', $talk, 'the assistant\'s tag, the record\'s tag once, the words');
	pg_assert_same(0, preg_match('/document\.forms|location\.search|FormData|serialize/', $talk), 'the talk reads nothing of the screen');
}

function test_panel_ask_talk_remembers_the_record()
{
	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);

	if ($code !== 0) {
		return;
	}

	$file = @tempnam(sys_get_temp_dir(), 'pgaskrec');

	if ($file === false) {
		return;
	}

	file_put_contents($file, "var window = {};\n" . file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_ask_talk.js') . <<<'JS'

var T = window.pgAskTalk;
var options = [{key: 'ai', channel_id: 3, prefix: '@ai '}];
var now = 1800000000000;
var base = {key: 'ai', channel_id: 3, root: 40, ids: [40], at: now - 1000, sent: now - 1000};
var talk = Object.assign({subject: 'order:1042'}, base);
process.stdout.write(JSON.stringify({
  kept: T.pack(talk).subject,
  back: T.unpack(JSON.parse(JSON.stringify(T.pack(talk))), now, options).talk.subject,
  plain: Object.keys(T.pack(base)).indexOf('subject'),
  junk: T.unpack(Object.assign({subject: 'order:1042 <b>'}, base), now, options).talk.subject,
  none: T.unpack(base, now, options).talk.subject,
  own: [T.ownText('@ai <#order:1042> Where is it?', '@ai '), T.ownText('@ai Where is it?', '@ai '), T.ownText('<#order:1042> mine', '@ai ')]
}));
JS
	);
	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);

	pg_assert_same(0, $code, 'the Node script runs: ' . implode("\n", array_slice($out, 0, 8)));
	$result = json_decode(implode("\n", $out), true);

	pg_assert_same('order:1042', $result['kept'], 'the kept talk remembers the record named last');
	pg_assert_same('order:1042', $result['back'], 'and reads it back');
	pg_assert_same(-1, $result['plain'], 'a talk about no record keeps the card\'s shape');
	pg_assert_same('', $result['junk'], 'a mangled value is no record');
	pg_assert_same('', $result['none'], 'a talk kept before is about none');
	pg_assert_same(array('Where is it?', 'Where is it?', '<#order:1042> mine'), $result['own'], 'the person sees their own words, without the tags the drawer added');

	$talk = file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_ask_talk.js');

	pg_assert_contains("fresh.addEventListener(\"click\", function () {\n            removed = false;\n            forget();", $talk, '"New chat" forgets the record: the chip is back');
	pg_assert_contains("if (carry) {\n                    talk.subject = subjectKey;\n                }", $talk, 'a line that carried the tag makes the talk about the record');
	pg_assert_contains('return Math.max(0, option.max - (subjectOn() ? subject.tag.length + 1 : 0));', $talk, 'the field\'s limit is lessened by the tag');
	pg_assert_contains('var subject = (data.about && data.about.tag', $talk, 'only the drawer\'s answer carries a record; the card\'s has none');
}
