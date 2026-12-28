<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for direct messages on the Workspace's screens: the list's "Direct
 * messages" (its rows, unread sum and limit, its gate in the payload and the
 * sync), the people "New direct message" offers, the commands "/" offers in
 * one, the talk's head in the channel view (assets/js/workspace.js) and the
 * doors that lead a talk between two people of the team there.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/command_registry.php');
require_once(__DIR__ . '/helpers/source_reader.php');

// The body of one method of the channel screen in workspace.js, or ''.
function workspace_direct_screen_test_method($name)
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace.js');

	if (!preg_match('/\n        ' . preg_quote($name, '/') . ': function \([^)]*\) \{\n(.*?)\n        \},\n/s', $source, $match)) {
		return '';
	}

	return $match[1];
}

function workspace_direct_screen_test_row($id, $unread, $name)
{
	return array(
		'channel_id'      => $id,
		'last_message_id' => $id * 10,
		'last_message_at' => 1000 - $id,
		'unread'          => $unread,
		'read_only'       => false,
		'person'          => array('id' => $id + 100, 'name' => $name, 'presence' => 'online'),
	);
}

// The rows keep ws_directs_for()'s order (newest line first), the unread
// sum is what the Workspace row adds, and 20 show before "Show all (n)".
function test_workspace_direct_side_rows_sum_and_limit()
{
	$side = ws_direct_side(array(
		workspace_direct_screen_test_row(7, 2, 'Ayşe'),
		workspace_direct_screen_test_row(3, 0, 'Can'),
		workspace_direct_screen_test_row(9, 5, 'Deniz'),
	));

	pg_assert_same(array(7, 3, 9), array_column($side['rows'], 'id'), 'the order is kept');
	pg_assert_same(7, $side['unread']);
	pg_assert_same(20, $side['shown']);
	pg_assert_same('Can', $side['rows'][1]['person']['name']);
	pg_assert_same(array('rows' => array(), 'unread' => 0, 'shown' => 20), ws_direct_side(array()));
}

// The payload and the sync carry them only while direct messages are on;
// the list's data is still empty for anybody outside the team.
function test_workspace_direct_side_payload_gate()
{
	$payload = pg_test_function_source('ws_side_payload');

	pg_assert_contains("'directs'  => ws_direct_on() ? ws_direct_side(ws_directs_for(\$viewer)) : null,", $payload);
	pg_assert_contains("'chat'     => ws_side_chat(),", $payload);
	pg_assert_same(array(), ws_side_payload(array('member' => false, 'id' => 5), 'channels'));

	$actions = pg_test_function_source('ws_handle_action');

	pg_assert_contains("\$out['directs'] = ws_direct_on() ? ws_direct_side(ws_directs_for(\$viewer)) : null;", $actions, 'the sync answer');
	pg_assert_contains("if (!ws_direct_on()) {\n                return ws_action_error(lang('Direct messages are not switched on.'));", $actions, 'the people list asks the same gate');

	$chat = pg_test_function_source('ws_side_chat');

	pg_assert_contains('if (!pg_chat_enabled()) {', $chat, '"Site visitors" only while the chat is on');
}

// "New direct message": the reader left out, online first, then away, then
// the rest, each part in the order given (by name).
function test_workspace_direct_people_online_first()
{
	$people = array(
		array('id' => 1, 'name' => 'Ali', 'presence' => 'offline'),
		array('id' => 2, 'name' => 'Banu', 'presence' => 'online'),
		array('id' => 3, 'name' => 'Cem', 'presence' => 'away'),
		array('id' => 4, 'name' => 'Dila', 'presence' => 'online'),
		array('id' => 5, 'name' => 'Ece', 'presence' => 'offline'),
	);

	pg_assert_same(array(2, 4, 3, 1), array_column(ws_direct_people_order($people, 5), 'id'));
	pg_assert_same(array(), ws_direct_people_order(array(), 1));
}

// "/" offers only commands whose action is classed as a message; a direct
// message refuses every other command, an application's too.
function test_workspace_direct_commands_are_messages()
{
	foreach (ws_direct_commands() as $command => $action) {
		pg_assert_true(isset(ws_command_registry()[$command]), $command . ' is a command');

		if ($action !== '') {
			pg_assert_same('message', ws_direct_action_class($action), '/' . $command . ' runs ' . $action);
		}
	}

	$direct = array('id' => 4, 'kind' => 'direct');

	pg_assert_false(ws_command_offered(null, 'task', $direct), '/task is not offered');
	pg_assert_false(ws_command_offered(null, 'poll', $direct), '/poll is not offered');
	pg_assert_true(ws_command_offered(null, 'task', array('id' => 4, 'kind' => 'public')), 'a channel keeps /task');

	$run = ws_command_run(array('id' => 1, 'member' => true), $direct, '/task Write the report');

	pg_assert_same('error', $run['type'] ?? '', 'a command written anyway is refused');

	$present = pg_test_function_source('ws_direct_present');

	pg_assert_contains("'commands'  => array_keys(ws_direct_commands()),", $present, 'the composer is told which');
}

// The head: the way back, the person (a press opens their card), "Online"
// or the last seen, search, the call and "…" with Notifications only; no
// tags, people, tabs, share mark or channel info.
function test_workspace_direct_head_parts()
{
	$head = workspace_direct_screen_test_method('drawDirect');

	pg_assert_true($head !== '', 'drawDirect() is found');

	foreach (array('channelsToggle()', 'avatar(person, ', 'personCardHook(who, channel, person, true)', 'fillDirectSeen(seen, person)', "t('channel_search')", 'PGWsCalls.headButtons(', 'self.directMenu()', 'self.composer()', 'self.drawMessages()') as $part) {
		pg_assert_contains($part, $head);
	}

	foreach (array('memberFaces', 'showMembers', 'ws-tabs', 'shareHeadButton', 'sharingButton', 'ws-head-tags', 'channelMenu', 'new_task') as $part) {
		pg_assert_false(strpos($head, $part) !== false, 'no ' . $part . ' in a direct message\'s head');
	}

	$menu = workspace_direct_screen_test_method('directMenu');

	pg_assert_contains("api('ws_channel_notify'", $menu);
	pg_assert_same(1, preg_match_all("/\\bapi\\('/", $menu), 'the menu does one thing: Notifications');

	$center = workspace_direct_screen_test_method('drawCenter');

	pg_assert_contains("if (channel.direct) {\n                self.drawDirect();", $center, 'a direct message takes its own view');
}

// The composer: "Message {name}", @ names nobody, the empty talk's line and
// the line of a talk whose other person left the team.
function test_workspace_direct_phone_way_back_is_the_arrow()
{
	$css = pg_test_css_bundle_text('assets/css/backend.min.css');

	pg_assert_true((bool) preg_match('/@media \(max-width: 767\.98px\) \{\s*\.ws-head-direct > \.ws-channels-toggle \{[^}]*width: 2rem;[^}]*\}\s*\.ws-head-direct > \.ws-channels-toggle > \.ws-channels-toggle-label \{\s*display: none;\s*\}/', $css), 'on a phone the word gives its room to the name');
	pg_assert_contains("toggle.setAttribute('aria-label', toggle.title);", (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace.js'), 'the arrow keeps its accessible name');
}

function test_workspace_direct_composer_and_lines()
{
	$js = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace.js');
	$strings = ws_direct_js_strings();

	pg_assert_contains("t('direct_message_to', self.channel.direct.person.name)", $js);
	pg_assert_contains("if ((mode === 'people') && self.channel && self.channel.direct) {\n                self.drawPicker([]);", $js);
	pg_assert_contains("t('dm_start', self.channel.direct.person.name)", $js);
	pg_assert_contains("t('dm_gone', direct.person.name)", $js);

	foreach (array('dm_new', 'dm_find', 'dm_none', 'dm_last_seen', 'dm_notify', 'dm_start', 'dm_gone') as $key) {
		pg_assert_true(isset($strings[$key]) && ($strings[$key] !== ''), $key . ' has its word');
		pg_assert_contains("t('" . $key . "'", $js, $key . ' is used');
	}

	pg_assert_contains('{1}', $strings['dm_start']);

	// The composer's menus offer nothing the server refuses there.
	pg_assert_contains("var direct = !!(self.channel && self.channel.direct);", $js);

	foreach (array("!!self.channel.can_post && !direct;", "direct ? null : { icon: 'bi-ui-checks'", "(BOOT.interact && !direct)", "(CFG.approvals && window.PGWsApprovals && !direct)") as $part) {
		pg_assert_contains($part, $js);
	}
}

// The doors: a person's Message goes to ?direct=N while direct messages are
// on; the chat's ?with=N and chat_open hand a person of the team there.
function test_workspace_direct_doors()
{
	$js = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace.js');

	pg_assert_contains("window.location.href = CFG.urls.workspace + '?direct=' + parseInt(userId, 10);", $js);

	$page = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/conversations.php');

	pg_assert_contains("\$pg_chat_direct = pg_chat_direct_url((int) (\$_GET['with'] ?? 0));", $page);

	$chat = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/chat.php');

	pg_assert_contains("return array('status' => 'success', 'data' => array('direct_url' => \$direct_url));", $chat);

	$workspace = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/workspace.php');

	pg_assert_contains("\$ws_direct = ws_direct_open(\$viewer, (int) \$_GET['direct']);", $workspace);

	// A team member's own "Chat" row is not drawn while the Workspace row is.
	$menu = pg_test_function_source('output_menu');

	pg_assert_contains('$menu_chat = empty($ws_menu_chat_in) ? pg_chat_menu_row() : null;', $menu);
}

// The list draws the section with its "+", the rows' faces and "Site
// visitors", and the Workspace row's count adds them.
function test_workspace_direct_side_section()
{
	$side = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace_side.js');

	pg_assert_contains("sectionToggle(chatsHead, 'directs', t('side_chats')", $side);
	pg_assert_contains("workspaceUrl('view=home&new=direct')", $side);
	pg_assert_contains("directRows.slice(0, (data.directs && data.directs.shown) || 20)", $side);
	pg_assert_contains("t('dm_visitors')", $side);
	pg_assert_contains('paintRowBadge(rowSum(data));', $side);
	pg_assert_true(strpos($side, "if (sections.indexOf('directs') !== -1) {") !== false);
	pg_assert_false(strpos(substr($side, (int) strpos($side, "if (sections.indexOf('directs') !== -1) {")), 'makeSortable') !== false, 'no drag');
}

// A direct message takes no scheduled message (ws_scheduled_message_save is
// an item there): the composer offers no "Send later" clock beside Send.
function test_workspace_direct_composer_no_send_later()
{
	$composer = workspace_direct_screen_test_method('composer');

	pg_assert_same('item', ws_direct_action_class('ws_scheduled_message_save'));
	pg_assert_contains('if (CFG.scheduled_messages && !self.era && !direct) {', $composer, 'the clock is left out in a direct message');
}

// The person card opened from a direct message's head offers no "Message"
// to that same person: it led back to the talk already open.
function test_workspace_direct_card_no_message_to_same_talk()
{
	$js = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace.js');

	pg_assert_contains("if ((person.id !== BOOT.me.id) && !(channel && channel.direct && channel.direct.person && (channel.direct.person.id === person.id))) {", $js);
}

// The list's face is 1.25rem: Bootstrap's .75rem presence dot with its 2px
// ring covered most of the letters, so the face takes a smaller dot.
function test_workspace_direct_side_face_dot()
{
	$css = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/css/backend.src.css');
	$start = (int) strpos($css, "\n.ws-side-face {");
	$rule = substr($css, $start, (int) strpos($css, '}', $start) - $start);

	pg_assert_contains('--bs-avatar-size: 1.25rem;', $rule);
	pg_assert_contains('--bs-avatar-status-size: .5rem;', $rule);
	pg_assert_contains('--bs-avatar-status-border-width: 1px;', $rule);
	pg_assert_contains('font-size: .5rem;', $rule);
}
