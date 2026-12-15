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
	pg_assert_contains("pg_panel_ask_shown(\$output_workspace_rights, \$output_ask_config, false) || pg_panel_ask_agents(),", $source, 'the config row first, the agents only when it says no');
	pg_assert_contains("pg_panel_ask_agents(),\n            \$user\n        );", $source, 'the right asked of the person validate_user() loaded (pg_assistant_panel_shown())');
	pg_assert_contains("(\$output_assistant_screen !== 'workspace.php')", $source, 'not on the Workspace screen');

	// Just before the bell in the bar; never in the drawer's tools.
	pg_assert_contains("' . \$output_ask_button . '\n                ' . \$output_bell_button . '", $source, 'the button before the bell');
	pg_assert_same(1, substr_count($source, '$output_ask_button . '), 'drawn in the bar only');
	pg_assert_false(strpos($source, "'tools' => array(\$output_search_button, \$output_quick_note, \$output_help_button, \$output_settings_button, \$output_bell_button),") === false, 'the menu drawer\'s tools are unchanged');

	// The column beside the bell's drawer, after the header, not inside .navbar.
	pg_assert_contains("' . \$output_bell_drawer . \$output_software_sidebar . \$output_settings_modal . \$output_ask_drawer . '", $source, 'the column beside the bell\'s drawer');
	pg_assert_contains("\$output_ask_drawer = pg_assistant_panel_column(\$output_assistant_open, \$output_assistant_screen);", $source, 'the Assistant column, not the drawer');
	pg_assert_false(strpos($source, 'pg_panel_ask_drawer()') !== false, 'the drawer is no longer printed');
	pg_assert_contains("\$output_ask_script = pg_js_bundle_tags_once('assets/js/pg_assistant.min.js');", $source, 'the bundle once, deferred');
	pg_assert_contains("'ask' => \$output_ask_shown,", $source, 'the account menu is told');
}

function test_panel_ask_button_markup()
{
	$button = pg_panel_ask_button();

	pg_assert_contains('<ul class="navbar-nav pg-ask-nav">', $button, 'its list carries the class the phone rule hides');
	pg_assert_contains('<button type="button" id="ask_toggle" class="nav-link nav-link-sm no-popover" aria-controls="assistant_panel" aria-pressed="false" data-pg-assistant-toggle', $button, 'it toggles the column');
	pg_assert_contains('aria-pressed="true"', pg_panel_ask_button(true), 'pressed while the column is open');
	pg_assert_false(strpos($button, 'data-bs-toggle') !== false, 'it opens no drawer');
	pg_assert_contains('<span class="bi bi-stars" aria-hidden="true"></span>', $button, 'the Assistant card\'s icon');
	pg_assert_contains('<span class="visually-hidden">Ask the assistant</span>', $button, 'a hidden label');
	pg_assert_contains('title="Ask the assistant"', $button, 'a title');

	$row = pg_panel_ask_menu_row();

	pg_assert_contains('<li class="sm:d-none pg-ask-menu-row">', $row, 'the account menu\'s item shows below 576 px only');
	pg_assert_contains('data-pg-assistant-open', $row, 'the column\'s script answers it');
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
	pg_assert_contains('data-pg-assistant-toggle data-pg-ask-kind="order" data-pg-ask-id="1042">', pg_panel_ask_button(), 'the pair on the button, nothing else');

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
		pg_assert_same(array(), array_values(array_diff(array_unique($keys[1]), array('kind', 'id', 'view'))), $name . ' reads only the kind, the id and the screen\'s source of the request');
		pg_assert_same(0, preg_match('/\$_(GET|POST|REQUEST|SERVER|COOKIE)\b/', $body), $name . ' reads nothing else of the request');
	}

	// The drawer script sends the button's two attributes and nothing of the
	// screen: no field, no form, no address, no markup.
	$drawer = file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_ask_drawer.js');

	preg_match_all('/request\.([a-z_]+) =/', $drawer, $keys);
	pg_assert_same(array('kind', 'id', 'view'), array_values(array_unique($keys[1])), 'the request carries the kind and the id, or the screen\'s source');
	pg_assert_same(0, preg_match('/\.value\b|FormData|serialize|document\.forms|location\.|innerHTML|outerHTML|innerText|querySelectorAll/', $drawer), 'the drawer script reads no field, form, address or markup of the screen');

	// The talk sends the person's words and, while the chip shows, the tag.
	$talk = file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_ask_talk.js');

	pg_assert_contains('body: option.prefix + ((carry && record) ? record.tag + " " : "") + text + ((carry && view) ? " (" + view.line + ")" : "")}', $talk, 'the assistant\'s tag, the record\'s tag once, the words, or the screen\'s line in brackets');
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
	pg_assert_contains("if (carry && record) {\n                    talk.subject = subjectKey;\n                }", $talk, 'a line that carried the tag makes the talk about the record');
	pg_assert_contains('return Math.max(0, option.max - (subjectOn() ? subjectCost : 0));', $talk, 'the field\'s limit is lessened by what the line carries');
	pg_assert_contains('var subjectCost = record ? record.tag.length + 1 : (view ? view.line.length + 3 : 0);', $talk, 'the tag and its space, or the line and its brackets');
	pg_assert_contains('var record = (data.about && data.about.tag', $talk, 'only the drawer\'s answer carries a record; the card\'s has none');
}

/**
 * The record kinds no list screen names, each with why.
 */
function panel_ask_test_list_kinds_left_out()
{
	return array(
		'file'           => 'no screen of its own in the panel',
		'product_group'  => 'view_product_groups.php is the folder tree of view_folders.php, not a list of groups',
		'cart_quote'     => 'its screen view_cart_quotes.php shows one cart\'s quotes and names that record',
		'receipt'        => 'no list screen of its own: receipts stand on the account\'s and the till\'s screens',
		'edoc'           => 'the e-document inbox is the provider\'s mailbox, read live; search_records reads stored documents only',
		'calendar_event' => 'the calendar screen draws a month, not a list; its events are read by date with search_records',
	);
}

/**
 * The reports of ws_report_ai_catalogue() no screen names, each with why.
 */
function panel_ask_test_reports_left_out()
{
	return array(
		'traffic'       => 'a section of the Visitors overview, which names the visitors report under the same right',
		'top_content'   => 'a section of the Visitors overview (Content)',
		'page_clicks'   => 'a section of the Visitors overview (Clicks and scrolling)',
		'lead_sources'  => 'a section of the Visitors overview (Sources)',
		'cart_recovery' => 'a section of the Visitors overview (Recovered carts)',
		'vitals'        => 'a section of the Visitors overview (Page Speed)',
		'delivery'      => 'no screen draws the whole report: the carrier scorecard and the problems list are parts of it',
		'customer_value' => 'the Customers Report\'s parts and stages change what it shows and are not yet named in words',
		'cash_flow'     => 'erp_cashflow.php draws two screens (the forecast and the flow) from one file; left for a step that names each',
		'seo_issues'    => 'the SEO findings sit on each page\'s and product\'s screen, not on one list',
	);
}

// The text of the screen's pg_panel_ask_view(...) call, '' for none.
function panel_ask_test_view_call($source)
{
	$at = strpos($source, 'pg_panel_ask_view(');

	if ($at === false) {
		return '';
	}

	$depth = 0;

	for ($i = $at + strlen('pg_panel_ask_view'), $n = strlen($source); $i < $n; $i++) {
		if ($source[$i] === '(') {
			$depth++;
		} elseif ($source[$i] === ')' && --$depth === 0) {
			return substr($source, $at, $i - $at + 1);
		}
	}

	return '';
}

function test_panel_ask_view_line()
{
	pg_assert_same('Orders · Status: Unpaid · Period: This month', pg_panel_ask_view_line('Orders', array('Status' => 'Unpaid', 'Period' => 'This month')), 'the name, then each filter as label and value');
	pg_assert_same('Orders', pg_panel_ask_view_line('Orders', array('Status' => '', 'Type' => null, 'Period' => '  ')), 'a filter left at "all" is left out');
	pg_assert_same('Orders · Status: Not paid', pg_panel_ask_view_line(" Orders\n", array("Status\t" => "<b>Not</b>\n  paid")), 'one line of plain words');
	pg_assert_same('Siparişler · Durum: Ödenmedi', pg_panel_ask_view_line('Siparişler', array('Durum' => 'Ödenmedi')), 'in the person\'s language');
	pg_assert_same('', pg_panel_ask_view_line('', array('Status' => 'Unpaid')), 'no name, no line');
	pg_assert_same('', pg_panel_ask_view_line(array('Orders'), array()), 'nor a name sent as a list');

	$long = pg_panel_ask_view_line('Products', array('Group' => str_repeat('ü', 400)));
	pg_assert_same(300, mb_strlen($long, 'UTF-8'), 'at most 300 characters');
	pg_assert_same('…', mb_substr($long, -1, 1, 'UTF-8'), 'cut with an ellipsis');
}

function test_panel_ask_view_on_the_button()
{
	pg_panel_ask_subject('task', 3);
	pg_panel_ask_view('View Orders', array('Status' => 'Complete', 'Order Type' => 'Online'), 'view_orders.php');
	pg_assert_contains('data-pg-assistant-toggle data-pg-ask-view="View Orders · Status: Complete · Order Type: Online" data-pg-ask-source="order">', pg_panel_ask_button(), 'the line and the source on the button');

	pg_panel_ask_view('View Orders', array('Status' => '<script>'), 'view_orders.php');
	pg_assert_same(false, strpos(pg_panel_ask_button(), '<script>'), 'escaped');

	pg_panel_ask_subject('order', 1042);
	pg_assert_contains('data-pg-ask-kind="order" data-pg-ask-id="1042">', pg_panel_ask_button(), 'a screen that names a record');
	pg_assert_same(false, strpos(pg_panel_ask_button(), 'data-pg-ask-view'), 'names no view');
	pg_panel_ask_subject('task', 3);

	pg_panel_ask_view('Settings', array(), 'settings.php');
	pg_assert_same(null, pg_panel_ask_view_named(), 'a screen no tool reads names nothing');
	pg_assert_same(false, strpos(pg_panel_ask_button(), 'data-pg-ask-'), 'and puts nothing on the button');

	pg_assert_same('', pg_panel_ask_view_source_of('report:settings'), 'an unknown source');
	pg_assert_same('', pg_panel_ask_view_source_of(array('order')), 'nor a list');
	pg_assert_same('report:sales', pg_panel_ask_view_source_of('report:sales'), 'a source of a screen');
}

function test_panel_ask_view_every_screen_maps_to_a_tool()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/report_ai.php');

	$types = ws_ref_types(panel_ask_test_viewer());
	$catalogue = ws_report_ai_catalogue();
	$screens = pg_panel_ask_view_screens();
	$named = array();

	foreach ($screens as $screen => $source) {
		if (strpos($source, 'report:') === 0) {
			pg_assert_true(isset($catalogue[substr($source, 7)]), $screen . ': ' . $source . ' is a report read_report reads');
		} else {
			pg_assert_true(!empty($types[$source]['record']), $screen . ': ' . $source . ' is a record kind search_records looks for');
		}
		$named[$source] = true;

		$file = (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $screen);
		$call = panel_ask_test_view_call($file);
		$at = strpos($file, 'pg_panel_ask_view(');

		pg_assert_true($call !== '', $screen . ' names its view');
		pg_assert_true($at === false || (strpos($file, "require_once(PG_FUNCTIONS_DIR . '/includes/fn/panel_ask.php');") !== false && strpos($file, "require_once(PG_FUNCTIONS_DIR . '/includes/fn/panel_ask.php');") < $at), $screen . ' loads the module first');
		pg_assert_true($at === false || strpos($file, 'pg_page_shell(', $at) !== false, $screen . ' names it before the header is printed');

		// A search text typed into the list is never a filter, nor anything
		// of the address bar's query read in the call.
		pg_assert_same(0, preg_match('/\$\w*(search|query|keyword)|\[\'(search|query|q|keyword)\'\]|\$_(GET|POST|REQUEST|COOKIE)/i', $call), $screen . ': no search text and no raw request in the line');
	}

	foreach ($types as $kind => $type) {
		if (empty($type['record'])) {
			continue;
		}
		pg_assert_true(isset($named[$kind]) !== isset(panel_ask_test_list_kinds_left_out()[$kind]), $kind . ': named by a list screen or left out with its reason, not both');
	}

	foreach ($catalogue as $key => $report) {
		pg_assert_true(isset($named['report:' . $key]) !== isset(panel_ask_test_reports_left_out()[$key]), $key . ': named by a report screen or left out with its reason, not both');
	}
}

function test_panel_ask_view_about_only_what_the_person_may_read()
{
	$types = ws_ref_types(panel_ask_test_viewer());
	$list = pg_panel_ask_view_about('order', $types, array(), false);

	pg_assert_same(array('text' => 'About: this list', 'icon' => 'bi-list-ul', 'remove' => 'Remove'), $list, 'a list');
	pg_assert_same(null, pg_panel_ask_view_about('order', ws_ref_types(panel_ask_test_viewer(false)), array(), false), 'no store right, no chip');

	$report = pg_panel_ask_view_about('report:sales', $types, array('orders:read'), false);

	pg_assert_same('About: this report', $report['text'] ?? null, 'a report');
	pg_assert_same('bi-bar-chart', $report['icon'] ?? null, 'its icon');
	pg_assert_same(null, pg_panel_ask_view_about('report:visitors', $types, array('orders:read'), false), 'a report the person may not open names nothing');
	pg_assert_same(null, pg_panel_ask_view_about('report:vat', $types, array('erp:read'), false), 'nor an ERP report while the ERP is off');
	pg_assert_same('About: this report', pg_panel_ask_view_about('report:vat', $types, array('erp:read'), true)['text'] ?? null, 'it is, while it runs');
	pg_assert_same(null, pg_panel_ask_view_about('report:cash_flow', $types, array('erp:read'), true), 'the cash flow asks the cash right');
	pg_assert_same(null, pg_panel_ask_view_about('settings', $types, array('orders:read'), true), 'an unknown source');

	$open = new ReflectionFunction('pg_panel_ask_open');
	$lines = file($open->getFileName());
	$body = implode('', array_slice($lines, $open->getStartLine() - 1, $open->getEndLine() - $open->getStartLine() + 1));

	pg_assert_contains('} elseif (!$pair && !empty($chat[\'options\']) && pg_panel_ask_view_source_of($source)) {', $body, 'a view only where no record is named and somebody can be asked');
	pg_assert_contains('pg_panel_ask_view_about($source, ws_ref_types($viewer), pg_panel_ask_owner_scopes($user), pg_panel_ask_erp_on())', $body, 'with the asker\'s rights, as read_report checks them');
}

function test_panel_ask_talk_remembers_the_view()
{
	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);

	if ($code !== 0) {
		return;
	}

	$file = @tempnam(sys_get_temp_dir(), 'pgaskview');

	if ($file === false) {
		return;
	}

	file_put_contents($file, "var window = {};\n" . file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_ask_talk.js') . <<<'JS'

var T = window.pgAskTalk;
var options = [{key: 'ai', channel_id: 3, prefix: '@ai '}];
var now = 1800000000000;
var base = {key: 'ai', channel_id: 3, root: 40, ids: [40], at: now - 1000, sent: now - 1000};
var line = 'View Orders · Status: Complete';
var hash = T.hash(line);
process.stdout.write(JSON.stringify({
  hash: hash,
  same: T.hash(line) === hash,
  other: T.hash(line + ' · Order Type: Online') !== hash,
  kept: T.pack(Object.assign({view: hash}, base)).view,
  back: T.unpack(JSON.parse(JSON.stringify(T.pack(Object.assign({view: hash}, base)))), now, options).talk.view,
  plain: Object.keys(T.pack(base)).indexOf('view'),
  junk: T.unpack(Object.assign({view: 'View Orders'}, base), now, options).talk.view,
  own: [T.ownText('@ai How many? (' + line + ')', '@ai ', line), T.ownText('@ai How many? (Products)', '@ai ', line), T.ownText('@ai (' + line + ')', '@ai ', line)]
}));
JS
	);
	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);

	pg_assert_same(0, $code, 'the Node script runs: ' . implode("\n", array_slice($out, 0, 8)));
	$result = json_decode(implode("\n", $out), true);

	pg_assert_same(1, preg_match('/^[0-9a-f]{8}$/', (string) $result['hash']), 'a hash of eight hex digits');
	pg_assert_true($result['same'] && $result['other'], 'the same line, the same hash; another line, another');
	pg_assert_same($result['hash'], $result['kept'], 'the kept talk remembers the line\'s hash, never its words');
	pg_assert_same($result['hash'], $result['back'], 'and reads it back');
	pg_assert_same(-1, $result['plain'], 'a talk that carried no line keeps the card\'s shape');
	pg_assert_same('', $result['junk'], 'words are no hash');
	pg_assert_same(array('How many?', 'How many? (Products)', '(' . 'View Orders · Status: Complete' . ')'), $result['own'], 'this screen\'s line comes off a restored line; another screen\'s stays as sent');

	$talk = file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_ask_talk.js');

	pg_assert_contains("if (carry && view) {\n                    talk.view = subjectKey;\n                }", $talk, 'a line that carried the screen\'s line remembers its hash');
	pg_assert_contains('return !!subject && !removed && ((record ? lastSubject : lastView) !== subjectKey);', $talk, 'the chip comes back only when the screen\'s line changes');
	pg_assert_contains('var view = (!record && data.view', $talk, 'a screen that names a record names no view');
}

function test_panel_ask_notice_names_each_channel()
{
	$options = array(array('key' => 'ai', 'channel' => 'general'), array('key' => 'claude', 'channel' => 'sales'));
	$store = pg_panel_ask_notice_store('/', 7);
	$notice = pg_panel_ask_notice($options, $store);

	pg_assert_same(array(
		'Your question and the record or list it names go to the assistant\'s model. The talk is kept in #general; everybody who reads it sees it.',
		'Your question and the record or list it names go to the assistant\'s model. The talk is kept in #sales; everybody who reads it sees it.',
	), $notice['lines'], 'one sentence per assistant, naming its channel');
	pg_assert_same('Got it', $notice['ok'], 'the quiet button');
	pg_assert_same($store, $notice['store'], 'kept under its own key');
	pg_assert_same(null, pg_panel_ask_notice(array(), $store), 'nobody to ask: no notice');
	pg_assert_same(null, pg_panel_ask_notice($options, ''), 'no key: no notice');
}

function test_panel_ask_notice_key_of_its_own()
{
	$notice = pg_panel_ask_notice_store('/', 7);

	pg_assert_same(1, preg_match('/^pg_ask_notice_[0-9a-f]{16}$/', $notice), 'a browser key of its own');
	pg_assert_true($notice !== pg_dashboard_v2_ai_chat_store('/', 7), 'not the talk\'s key, which "New chat" empties');
	pg_assert_true($notice !== pg_panel_ask_notice_store('/', 8), 'one a person');
	pg_assert_true($notice !== pg_panel_ask_notice_store('/shop/', 7), 'one a site');

	$open = new ReflectionFunction('pg_panel_ask_open');
	$lines = file($open->getFileName());
	$body = implode('', array_slice($lines, $open->getStartLine() - 1, $open->getEndLine() - $open->getStartLine() + 1));

	pg_assert_contains("pg_panel_ask_notice(\$chat['options'], pg_panel_ask_notice_store(", $body, 'the drawer\'s action answers the notice; the card\'s data has none');
}

function test_panel_ask_notice_in_the_drawer()
{
	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);

	if ($code !== 0) {
		return;
	}

	$file = @tempnam(sys_get_temp_dir(), 'pgasknotice');

	if ($file === false) {
		return;
	}

	file_put_contents($file, "var window = {};\n" . file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_ask_talk.js') . <<<'JS'

var T = window.pgAskTalk;
var notice = {store: 'pg_ask_notice_0123456789abcdef', ok: 'Got it', lines: ['Kept in #general.']};
process.stdout.write(JSON.stringify([
  T.noticeDue(notice, null),
  T.noticeDue(notice, 1),
  T.noticeDue(null, null),
  T.noticeDue({store: '', ok: 'Got it', lines: ['x']}, null),
  T.noticeDue({store: 'k', ok: 'Got it', lines: []}, null)
]));
JS
	);
	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);

	pg_assert_same(0, $code, 'the Node script runs: ' . implode("\n", array_slice($out, 0, 8)));
	pg_assert_same(array(true, false, false, false, false), json_decode(implode("\n", $out), true), 'shown until the browser keeps it seen; never without a key or a sentence');

	$talk = file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_ask_talk.js');

	pg_assert_contains('var notice = (opts.foot && noticeDue(data.notice, storeRead(data.notice && data.notice.store))) ? data.notice : null;', $talk, 'only in the drawer, only while not yet seen');
	pg_assert_contains('noticeBox = el("div", "pg-result pg-ask-notice");', $talk, 'the look\'s result line');
	pg_assert_contains('el("span", "pg-icon-tile pg-tone-gray")', $talk, 'neutral');
	pg_assert_contains('el("button", "pg-button pg-button-quiet pg-button-sm pg-ask-notice-ok", notice.ok)', $talk, 'the quiet button "Got it"');
	pg_assert_contains('storeWrite(notice.store, 1);', $talk, 'remembered in the browser');
	pg_assert_contains("ui.onSend(function (text, done) {\n            // Sending the first line with the notice in view counts as having seen it.\n            noticeSeen();", $talk, 'sending counts as having seen it');

	// "New chat" empties the talk's key only.
	$fresh = substr($talk, strpos($talk, 'fresh.addEventListener("click"'), 300);
	pg_assert_false(strpos($fresh, 'notice') !== false, '"New chat" does not drop the notice\'s key');
	pg_assert_same(1, substr_count($talk, 'storeWrite(notice.store'), 'the notice\'s key is written in one place and never emptied');
}
