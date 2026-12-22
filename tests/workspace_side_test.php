<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Workspace list of the main menu (includes/workspace/nav.php,
 * assets/js/workspace_side.js): which screen a file is, what each place is
 * gated by, the box the menu prints, the data printed with the page, the
 * words the script draws with, and where the list's data may be read.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// The module files hold functions and constants only; loading them runs nothing.
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/actions.php');
require_once(PG_FUNCTIONS_DIR . '/includes/panel/actions.php');
require_once(__DIR__ . '/helpers/source_reader.php');

// Every flag of ws_nav_groups() on, for the tests that switch one off.
function workspace_side_test_flags($changes = array())
{
	return array_merge(array(
		'base'          => '/pg/',
		'notes'         => true,
		'wtables'       => true,
		'calendar_feed' => true,
		'actions'       => true,
		'messages'      => true,
		'flows'         => true,
		'mcp'           => true,
	), $changes);
}

// The keys of one group of ws_nav_groups().
function workspace_side_test_keys($groups, $group)
{
	return array_map(function ($item) {
		return $item['key'];
	}, $groups[$group]);
}

function test_workspace_side_screen_names_the_workspace_screens()
{
	pg_assert_same('channels', ws_side_screen('/pinegrap/workspace.php'), 'the channel screen');
	pg_assert_same('tasks', ws_side_screen('/pinegrap/workspace_tasks.php'));
	pg_assert_same('notes', ws_side_screen('workspace_notes.php'));
	pg_assert_same('wtables', ws_side_screen('/pinegrap/workspace_wtables.php'));
	pg_assert_same('board', ws_side_screen('/a/b/workspace_board.php'));
	pg_assert_same('calendar', ws_side_screen('/pinegrap/workspace_calendar.php'));
	pg_assert_same('calendar_feed', ws_side_screen('/pinegrap/workspace_calendar_feed.php'));
	pg_assert_same('timeline', ws_side_screen('/pinegrap/workspace_timeline.php'));
	pg_assert_same('flows', ws_side_screen('/pinegrap/workspace_flows.php'));
	pg_assert_same('mcp', ws_side_screen('/pinegrap/workspace_mcp.php'));
	pg_assert_same('', ws_side_screen('/pinegrap/workspace_mail.php'), 'E-mail is read in Communication');
	pg_assert_same('settings', ws_side_screen('/pinegrap/workspace_settings.php'));
	pg_assert_same('settings', ws_side_screen('/pinegrap/workspace_template.php'), 'a template is written from the settings');
	pg_assert_same('settings', ws_side_screen('/pinegrap/settings_workspace_channels.php'), 'the Workspace categories of Site Settings, as a page');
	pg_assert_same('tasks', ws_side_screen('C:\\inetpub\\pinegrap\\workspace_tasks.php'), 'a Windows path');
}

function test_workspace_side_screen_is_empty_elsewhere()
{
	foreach (array('', '/pinegrap/toolbar.php', '/pinegrap/view_orders.php', '/pinegrap/workspace_notes_export.php',
		'/pinegrap/workspace_guest.php', '/pinegrap/workspace_approval.php', '/pinegrap/workspace_ical.php', '/pinegrap/api.php') as $file) {
		pg_assert_same('', ws_side_screen($file), $file);
	}
}

function test_workspace_side_nav_keeps_every_place_under_its_gate()
{
	$staff = ws_nav_groups(array('role' => 1, 'settings' => true), workspace_side_test_flags());

	pg_assert_same(array('home'), workspace_side_test_keys($staff, 'top'), 'Today alone at the top');
	pg_assert_same(array('tasks', 'notes', 'wtables', 'flows', 'calendar', 'my_calendar', 'board', 'timeline'), workspace_side_test_keys($staff, 'tools'), 'the tiles, My Tasks first');
	pg_assert_same(array('scheduled', 'mcp', 'calendar_feed', 'archived', 'audit'), workspace_side_test_keys($staff, 'more'), 'behind More');
	pg_assert_same(array('settings'), workspace_side_test_keys($staff, 'head'), 'the settings gear sits in the head');

	// The bell is the one inbox: the list has no entry of its own for it.
	foreach (array('head', 'top', 'tools', 'more') as $group) {
		pg_assert_false(in_array('inbox', workspace_side_test_keys($staff, $group), true), 'no Inbox entry in ' . $group);
	}

	// A member of the team without staff's role or the settings right.
	$member = ws_nav_groups(array('role' => 3, 'settings' => false), workspace_side_test_flags());

	pg_assert_same(array('scheduled', 'mcp', 'calendar_feed', 'archived'), workspace_side_test_keys($member, 'more'), 'the private channels audit is staff\'s');
	pg_assert_same(array(), $member['head'], 'no settings without the right');

	$none = ws_nav_groups(array('role' => 3, 'settings' => false), workspace_side_test_flags(array(
		'notes' => false, 'wtables' => false, 'calendar_feed' => false, 'actions' => false, 'messages' => false, 'flows' => false, 'mcp' => false,
	)));

	pg_assert_same(array('home'), workspace_side_test_keys($none, 'top'), 'every member has Today');
	pg_assert_same(array('tasks', 'calendar', 'my_calendar', 'board', 'timeline'), workspace_side_test_keys($none, 'tools'), 'only the screens every member has');
	pg_assert_same(array('archived'), workspace_side_test_keys($none, 'more'));
}

function test_workspace_side_nav_scheduled_is_one_entry()
{
	$actions = ws_nav_groups(array('role' => 1, 'settings' => true), workspace_side_test_flags());
	$labels = array();

	foreach ($actions['more'] as $item) {
		if ($item['key'] === 'scheduled') {
			$labels[] = $item['label'];
		}
	}

	pg_assert_same(array(lang('Scheduled actions')), $labels, 'actions first');

	// Staff whose actions Flows lists keep their scheduled messages here.
	$messages = ws_nav_groups(array('role' => 1, 'settings' => true), workspace_side_test_flags(array('actions' => false)));
	$labels = array();

	foreach ($messages['more'] as $item) {
		if ($item['key'] === 'scheduled') {
			$labels[] = $item['label'];
		}
	}

	pg_assert_same(array(lang('Scheduled messages')), $labels);
}

function test_workspace_side_nav_keeps_key_label_icon_url()
{
	$nav = ws_side_nav(array(
		'top'  => array(array('key' => 'home', 'label' => 'Overview', 'icon' => 'bi-house', 'url' => '/w.php', 'rail' => false, 'extra' => 1)),
		'tools' => array(array('key' => 'board', 'label' => 'Planning Board', 'short' => 'Board', 'icon' => 'bi-calendar-week', 'url' => '/b.php')),
	));

	pg_assert_same(array('head', 'top', 'tools', 'more'), array_keys($nav), 'every group, in the order drawn');
	pg_assert_same(array('key' => 'home', 'label' => 'Overview', 'short' => 'Overview', 'icon' => 'bi-house', 'url' => '/w.php'), $nav['top'][0], 'a place without a short name shows its name');
	pg_assert_same('Board', $nav['tools'][0]['short'], 'a tile\'s short name');
	pg_assert_same(array(), $nav['head'], 'an empty group stays a list');
}

function test_workspace_side_markup_is_an_empty_box_with_its_words()
{
	$html = ws_side_markup(array(
		'api'     => '/pinegrap/api.php',
		'loading' => 'Yükleniyor…',
		'error'   => 'Say "no" & <stop>',
		'retry'   => 'Try again',
	));

	pg_assert_contains('id="ws-menu-side"', $html, 'the id that brings the --ws-* tokens');
	pg_assert_contains('data-ws-side-api="/pinegrap/api.php"', $html);
	pg_assert_contains('data-ws-side-error="Say &quot;no&quot; &amp; &lt;stop&gt;"', $html, 'words escaped');
	pg_assert_contains('role="status"', $html, 'the grey rows say they wait');
	pg_assert_false(strpos($html, '<a') !== false, 'no link before the list is drawn');
	pg_assert_false(strpos($html, '<form') !== false, 'no form for Ctrl+S to find');
	pg_assert_false(strpos($html, 'data-ws-side-target') !== false, 'no target outside the toolbar');
	pg_assert_false(strpos($html, 'data-pg-menu-auto') !== false, 'opens by itself only when asked');

	$toolbar = ws_side_markup(array('api' => '/a.php', 'target' => '_parent', 'auto' => true));

	pg_assert_contains('data-ws-side-target="_parent"', $toolbar, 'the toolbar frame leaves for the whole window');
	pg_assert_contains('data-pg-menu-auto', $toolbar);
}

function test_workspace_side_markup_opens_a_panel_of_the_menu()
{
	$html = ws_side_markup(array('api' => '/a.php'));

	pg_assert_false(pg_menu_row_opens_panel($html, 'workspace.php'), 'no link in it to count');
	pg_assert_true(pg_menu_row_has_panel(array('panel' => true, 'href' => 'workspace.php'), $html), 'the row asks for its panel');
}

function test_workspace_side_inline_escapes_markup()
{
	$html = ws_side_inline(array('v' => 1, 'channels' => array(array('id' => 1, 'name' => '</script><img src=x onerror=alert(1)>'))));

	pg_assert_contains('<script type="application/json" id="ws-side-data">', $html);
	pg_assert_same(1, substr_count($html, '</script'), 'the only </script is the closing tag');
	pg_assert_false(strpos($html, '<img') !== false, 'no markup inside the data');

	$decoded = json_decode(substr($html, strlen('<script type="application/json" id="ws-side-data">'), -strlen('</script>')), true);

	pg_assert_same('</script><img src=x onerror=alert(1)>', $decoded['channels'][0]['name'], 'the name reads back as it was');
	pg_assert_same('', ws_side_inline(array()), 'nothing for an empty payload');
}

function test_workspace_side_payload_is_empty_for_anybody_outside_the_team()
{
	pg_assert_same(array(), ws_side_payload(array('id' => 5, 'role' => 3, 'member' => false), 'tasks'), 'a site member');
	pg_assert_same(array(), ws_side_payload(array('id' => 0), ''), 'nobody');
}

function test_workspace_side_strings_cover_the_renderer()
{
	$script = pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace_side.js');

	preg_match_all("/\\bt\\('([a-z_]+)'/", $script, $used);

	$used = array_values(array_unique($used[1]));
	$keys = ws_side_js_keys();

	sort($used);

	foreach ($used as $key) {
		pg_assert_true(in_array($key, $keys, true), 'workspace_side.js draws ' . $key . ' with a word ws_side_js_keys() names');
	}

	$strings = ws_side_js_strings();

	foreach ($keys as $key) {
		pg_assert_true(isset($strings[$key]) && ($strings[$key] !== ''), $key . ' has its word in the screen\'s own set');
	}
}

function test_workspace_side_keys_follow_the_layout()
{
	$keys = ws_side_js_keys();

	foreach (array('channels', 'side_branch_show', 'pal_open', 'new_channel', 'grp_new') as $key) {
		pg_assert_true(in_array($key, $keys, true), $key . ' is a word of the list');
	}

	foreach (array('search_messages', 'my_channels', 'other_channels', 'pinned', 'th_section', 'th_mine', 'tour_start') as $key) {
		pg_assert_false(in_array($key, $keys, true), $key . ' is no longer drawn');
	}

	pg_assert_same(lang('Show discussions'), ws_side_js_strings()['side_branch_show'] ?? '', 'a shut branch\'s fold');
}

// One search field opens the workspace search; the message search input,
// the sticky foot and the tour button are gone (the tour is played from the
// channel's header).
function test_workspace_side_head_is_one_search_field()
{
	$script = pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace_side.js');

	pg_assert_false(strpos($script, "t('search_messages')") !== false, 'no message search input');
	pg_assert_false(strpos($script, 'ws-side-foot') !== false, 'no sticky foot');
	pg_assert_false(strpos($script, 'hooks.search') !== false, 'the message search hook is not called');
	pg_assert_contains('hooks.palette', $script, 'the search field opens the palette on the channel screen');
	pg_assert_contains("view=home&palette=1", $script, 'and links to it elsewhere');
	pg_assert_false(strpos($script, 'data-ws-tour') !== false, 'no tour button in the list');
	pg_assert_false(strpos($script, 'hooks.tour') !== false, 'the tour hook is not called');
	// No Notifications row: a notification is counted on the row of the
	// place it is in, read out with its own word.
	pg_assert_false(strpos($script, 'ws-side-notify') !== false, 'no Notifications row');
	pg_assert_false(strpos($script, 'paintNotifyCount') !== false, 'nor its count');
	pg_assert_false(strpos($script, "pgBellOpen('workspace')") !== false, 'the list opens no bell itself');
	pg_assert_false(isset(ws_side_js_strings()['side_notify']) || isset(ws_side_js_strings()['side_notify_unread']), 'the row\'s words are gone');
	pg_assert_same(ws_js_template('{var:1} notification(s)', 1), ws_side_js_strings()['side_notices'] ?? '', 'the accent count\'s word');
	pg_assert_contains("t('side_notices', shown)", $script, 'read out on the accent count');
	pg_assert_contains("' ws-notjoined'", $script, 'channels not joined are dimmed');
}

// The list's data is read only where it is drawn at once: a page that
// never opens the panel pays for none of it, and the endpoint never marks
// the person as looking at the workspace.
function test_workspace_side_data_is_read_only_where_it_is_drawn()
{
	$menu = pg_test_function_source('output_menu');
	$slot = substr($menu, strpos($menu, '// WORKSPACE. Slot 23'));
	$slot = substr($slot, 0, strpos($slot, '// SYSTEM TOOLS.'));

	foreach (array('ws_channels_for(', 'ws_groups_for(', 'ws_threads_for(') as $call) {
		pg_assert_false(strpos($slot, $call) !== false, 'slot 23 does not call ' . $call . ' itself');
	}

	pg_assert_same(1, substr_count($slot, 'ws_side_payload('), 'one read of the list');
	pg_assert_contains("if (\$ws_side_screen !== '') {\n                require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');\n                \$menu_tail .= ws_side_inline(ws_side_payload(", $slot, 'and only on a workspace screen, with the module loaded');

	$actions = pg_test_function_source('ws_handle_action');
	$case = substr($actions, strpos($actions, "case 'ws_side':"));
	$case = substr($case, 0, strpos($case, "case 'ws_channels':"));

	pg_assert_contains('Cache-Control: private, no-store', $case, 'the answer is not kept');
	pg_assert_false(strpos($case, 'ws_sync_seen') !== false, 'opening the list is not looking at the workspace');
	pg_assert_contains('ws_side_payload($viewer', $case);

	$row = pg_panel_action('ws_side');

	pg_assert_same('pg_panel_ws', $row['handler'], 'the workspace door, with its session and member checks');
	pg_assert_true($row['token'], 'the form token is checked');
}

// The channel screen draws the list again only when what ws_sync answers
// differs from the last answer; discussions with the same last message
// second came back in either order, and the list was drawn again on every
// poll (the open tour step lost its ring with it).
function test_workspace_side_discussions_come_in_one_order()
{
	pg_assert_contains('ORDER BY c.last_message_at DESC, c.id DESC', pg_test_function_source('ws_threads_for'), 'a tie keeps its order');
}

// The two buttons beside the panel's name are squares, so the solid New
// channel button is a circle: narrowed to 1.625rem and still 1.9rem tall it
// was drawn as an upright oval against the menu's edge.
function test_workspace_side_head_tools_are_round()
{
	$css = (string) pg_test_css_bundle_text('assets/css/backend.min.css');

	pg_assert_true((bool) preg_match('/#menu \.pg-menu-panel-head \.ws-side-head-tools \.ws-side-tool \{[^}]*width: 1\.75rem;[^}]*height: 1\.75rem;[^}]*\}/', $css), 'the head buttons are squares');
	pg_assert_false((bool) preg_match('/\.ws-side-head-tools \.ws-side-tool \{[^}]*width: 1\.625rem;/', $css), 'no narrowed, taller-than-wide button');
}

// New group is the second row of the Channels heading's "+" menu, no row
// of the list.
function test_workspace_side_new_group_keeps_its_place()
{
	$script = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace_side.js');
	$add = strpos($script, "'section-add:channels'");
	$menu = strpos($script, "{ icon: 'bi-folder-plus', label: t('grp_new'), action: function () { hooks.newGroup(); } }");

	pg_assert_true(($menu !== false) && ($add !== false) && ($menu < $add), 'New group is in the menu of the Channels heading\'s "+"');
	pg_assert_contains("if (manage && (typeof hooks.addMenu === 'function')", $script, 'the menu only for whoever manages the groups');
	pg_assert_false(strpos($script, "'ws-group-new") !== false, 'no row of its own in the list');
}

// A row of the list (board L3 of plans/workspace-interface): the channel's
// tile, the marks at its end, the pin and "⋯" on pointing only, a muted
// channel's dot in the place of its count.
function test_workspace_side_rows_carry_their_marks()
{
	$script = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace_side.js');
	$css = (string) pg_test_css_bundle_text('assets/css/backend.min.css');

	pg_assert_contains("el('span', 'pg-icon-tile ws-side-ch-tile'", $script, 'channelIcon() draws the look\'s icon tile');
	pg_assert_true((bool) preg_match('/\.ws-menu-side \.ws-side-ch-tile \{[^}]*width: 18px;[^}]*height: 18px;/', $css), 'an 18 px tile');
	pg_assert_true((bool) preg_match('/\.ws-menu-side \.ws-channel-link \{[^}]*min-height: calc\(30px - \.3rem \+ var\(--ws-row-y, \.3rem\)\);/', $css), '30 px rows, through the density token');
	pg_assert_contains('--pg-tone: var(--ws-ch);', $css, 'the tile takes the channel\'s colour');

	// The pin no longer stands on a pinned row: it shows with "⋯" on pointing.
	pg_assert_true((bool) preg_match('/\.ws-menu-side \.ws-side-row-tools \{[^}]*display: none;/', $css), 'the row\'s tools hide until pointed at');
	pg_assert_contains('.ws-menu-side .ws-channel-link.ws-side-has-tools:hover .ws-side-row-tools {', $css);
	pg_assert_contains('.ws-menu-side .ws-channel-link.ws-side-has-tools:hover .ws-side-marks:not(.ws-side-marks-join) {', $css, 'and take the marks\' place');
	pg_assert_contains("hooks.channelMenu(channel, rect.left, rect.bottom)", $script, '"⋯" opens the channel\'s menu');
	pg_assert_contains("node.setAttribute('aria-hidden', 'true');", $script, 'the shortcuts inside a link stay out of its name');

	// Muted: a struck bell, a dot for unread, a mention still counted.
	pg_assert_contains("var muted = channel.notify === 'none';", $script);
	pg_assert_contains("icon('bi-bell-slash', 'ws-side-muted-bell')", $script);
	pg_assert_contains("el('span', 'ws-side-dot')", $script);
	pg_assert_true(strpos($script, 'if (channel.mentions) {') < strpos($script, "el('span', 'ws-side-dot')"), 'a mention wins over the dot');

	// The draft's pencil, from the composer's own slot.
	pg_assert_contains("draftFresh(window.localStorage.getItem(draftKey(data.draft.site, data.draft.me, channelId, threadId))", $script, 'the row reads the composer\'s slot');
	pg_assert_contains("window.addEventListener('storage'", $script, 'another tab\'s draft redraws the row');
	pg_assert_contains("'draft'    => array('site' => OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/api.php', 'me' => (int) \$viewer['id'])", pg_test_function_source('ws_side_payload'), 'the payload names the site and the reader as the key needs them');
	pg_assert_contains("'api_url'      => \$base . 'api.php'", (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/screen.php'), 'the same site the composer\'s config gives');

	// The pinned part's hairline; section names without capitals.
	pg_assert_true((bool) preg_match('/\.ws-menu-side \.ws-side-pinned:not\(:last-child\) \{[^}]*border-bottom: 1px solid/', $css), 'a hairline under the pinned channels');
	pg_assert_true((bool) preg_match('/\.ws-menu-side \.ws-side-title \{[^}]*text-transform: none;/', $css), 'section names as written');
}

// The script's channelLink(), the row of a channel.
function workspace_side_test_channel_link()
{
	$script = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace_side.js');
	$start = strpos($script, '        function channelLink(channel, box, sortable, shutThreads) {');
	pg_assert_true($start !== false, 'channelLink() is found');

	return (string) substr($script, (int) $start, (int) strpos($script, '        function branchLink(thread) {') - (int) $start);
}

// A channel's row keeps the keyboard's focus when the list is drawn again
// (a sync, a fold, a pin): draw() gives the focus back by data-ws-side-key,
// which the channel's row lacked, so the focus fell to the page.
function test_workspace_side_channel_row_keeps_focus()
{
	pg_assert_contains("node.setAttribute('data-ws-side-key', 'c:' + channel.id);", workspace_side_test_channel_link(), 'the row is found again after a draw');
}

// A name the column cuts shows whole on pointing, as a discussion's and a
// direct message's rows already did: a channel's row and a group's heading
// had no tooltip, so a long name could not be read in the list.
function test_workspace_side_cut_names_show_whole()
{
	$script = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace_side.js');
	$row = workspace_side_test_channel_link();

	pg_assert_contains("node.title = channel.name;", $row, 'the channel\'s name in its tooltip');
	pg_assert_contains("+ (channel.joined ? '' : ' ws-notjoined') + ' no-popover'", $row, 'a plain tooltip, not the title popover');
	pg_assert_contains("toggle.title = item.name + ' \\u00b7 ' + (shut ? t('grp_expand') : t('grp_collapse'));", $script, 'the group\'s name, then what a click does');
}

// The channels not joined that stand in no group wait behind one row that
// opens them in place, its state the person's; Join only where the screen
// can join.
function test_workspace_side_join_row_is_a_fold()
{
	$script = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace_side.js');

	pg_assert_contains("var joinOpen = !!readKept('ws-side-open').join;", $script, 'the fold is kept in ws-side-open');
	pg_assert_contains("writeKept('ws-side-open', 'join', !joinOpen);", $script);
	pg_assert_contains("t('side_join', others.length)", $script, 'it counts the channels behind it');
	pg_assert_contains("others.filter(function (channel) { return now.channel === channel.id; })", $script, 'closed, the open channel still shows');
	pg_assert_contains("typeof hooks.joinChannel === 'function'", $script, 'Join only on the channel screen');
	pg_assert_contains("api('ws_channel_join', { channel_id: channel.id })", (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace.js'));
	pg_assert_same(lang('Search or go to'), ws_side_js_strings()['side_find'] ?? '', 'the search field\'s words');
	pg_assert_same(lang(array('string' => '{var:1} channels you could join', 'vars' => '{1}')), ws_side_js_strings()['side_join'] ?? '');
}

// Pointing at a row puts "⋯" in the place of its marks; Join, a mark of a
// channel not joined, stood among them, so it vanished as the pointer came
// to click it. Marks holding Join stay while the row is pointed at.
function test_workspace_side_join_stays_while_pointed_at()
{
	$css = (string) pg_test_css_bundle_text('assets/css/backend.min.css');

	pg_assert_contains("marks.classList.add('ws-side-marks-join');", workspace_side_test_channel_link(), 'the marks say they hold Join');
	pg_assert_contains('.ws-menu-side .ws-channel-link.ws-side-has-tools:hover .ws-side-marks:not(.ws-side-marks-join) {', $css, 'pointing hides only marks without Join');
	pg_assert_false(strpos($css, '.ws-menu-side .ws-channel-link.ws-side-has-tools:hover .ws-side-marks {') !== false, 'no rule hides every row\'s marks');
}

// The tour is played from the channel's header and, where the header is too
// narrow for its buttons, from the channel's menu; it no longer waits for a
// button in the list, and no step points at an entry the list has lost.
function test_workspace_tour_plays_from_the_channel_header()
{
	$js = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace.js');
	$tour = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace_tour.js');

	preg_match('/\n        drawCenter: function \(\) \{\n(.*?)\n        \},\n/s', $js, $center);
	preg_match('/\n        channelMenu: function \(\) \{\n(.*?)\n        \},\n/s', $js, $menu);

	pg_assert_contains("'bi-signpost-split', t('tour_start')", $center[1] ?? '', 'the header has the tour button');
	pg_assert_contains("setAttribute('data-ws-tour', '1')", $center[1] ?? '', 'which the last step rings');
	pg_assert_contains("item(t('tour_start'), 'bi-signpost-split', function () { self.startTour(); }, 'ws-head-narrow');", $menu[1] ?? '', 'on a phone the channel menu has it');
	pg_assert_contains('window.PGWsSide.attached()', $tour, 'the tour waits for the list to be drawn on the screen');
	pg_assert_false(strpos($tour, 'ws-side-head-tools') !== false, 'not for a button in the list\'s head');

	// The steps read from their source: building them asks the database
	// which screens the site has.
	preg_match_all("/'target'\\s*=>\\s*array\\(([^)]*)\\)/", pg_test_function_source('ws_tour_steps'), $found);

	$targets = $found[1];

	pg_assert_false(strpos(implode(' ', $targets), 'data-ws-nav="inbox"') !== false, 'no step on the Inbox entry');
	pg_assert_true(in_array("'#notification_toggle'", $targets, true), 'the notifications step rings the bell');
	pg_assert_same("'#ws-root .ws-head [data-ws-tour]'", end($targets), 'the last step rings the header\'s tour button');
}

// The list's rows carry their notifications' count and the payload their
// sum; the bootstrap and sync answers carry them, and no longer the whole
// inbox's count. The menu's slot reads only the bounded count outside the
// screen branch, with its file loaded.
function test_workspace_side_payload_carries_the_notices()
{
	$payload = pg_test_function_source('ws_side_payload');

	pg_assert_contains('$places = ws_notice_apply($viewer, ws_channels_for($viewer, false, WS_SIDE_UNREAD_CAP), ws_threads_for($viewer), $nav[\'tools\']);', $payload, 'the rows and the tools dock\'s cells come through ws_notice_apply()');
	pg_assert_contains("\$nav['tools'] = \$places['tools'];", $payload, 'each cell carries its notices');
	pg_assert_contains("'nav'      => \$nav,", $payload);
	pg_assert_contains("'notices'  => \$places['sum'],", $payload, 'the sum');
	pg_assert_contains("'channels' => \$places['channels'],", $payload);
	pg_assert_contains("'threads'  => \$places['threads'],", $payload);
	pg_assert_false(strpos($payload, "'inbox'") !== false, 'no inbox count in the payload');
	pg_assert_false(strpos($payload, 'ws_inbox_unread_count(') !== false, 'nor its query');

	$actions = pg_test_function_source('ws_handle_action');
	$boot = substr($actions, strpos($actions, "case 'ws_bootstrap':"));
	$boot = substr($boot, 0, strpos($boot, "case 'ws_side':"));

	pg_assert_contains("'notices'     => !\$workspace ? 0 : (\$lean ? null : \$places['sum']),", $boot, 'the lean bootstrap gives null as for inbox');
	pg_assert_contains("'channels'    => !\$workspace ? array() : (\$lean ? null : \$places['channels']),", $boot);
	pg_assert_contains("'threads'     => !\$workspace ? array() : (\$lean ? null : \$places['threads']),", $boot);
	pg_assert_contains("\$out['notices'] = \$places['sum'];", $actions, 'the sync answer');
	pg_assert_contains("\$out['threads'] = \$places['threads'];", $actions);
	pg_assert_contains("'tool_notices' => !\$workspace ? array() : (\$lean ? null : \$places['tool_notices']),", $boot, 'the cells\' part of the sum');
	pg_assert_contains("\$out['tool_notices'] = \$places['tool_notices'];", $actions);
	pg_assert_false(strpos($boot, "'inbox'") !== false, 'the bootstrap carries no inbox count');
	pg_assert_false(strpos($actions, "\$out['inbox']") !== false, 'nor the sync answer');

	$menu = pg_test_function_source('output_menu');
	$slot = substr($menu, strpos($menu, '// WORKSPACE. Slot 23'));
	$slot = substr($slot, 0, strpos($slot, '// SYSTEM TOOLS.'));

	foreach (array('ws_notice_lines(', 'ws_notice_apply(', 'ws_notice_places(', 'ws_inbox_unread_count(') as $call) {
		pg_assert_false(strpos($slot, $call) !== false, 'slot 23 does not call ' . $call);
	}

	pg_assert_contains("require_once(PG_FUNCTIONS_DIR . '/includes/workspace/notice_places.php');", $slot, 'the placed notices\' file is loaded');
	pg_assert_contains("\$menu_items[23]['badge'] = (\$ws_menu_talks ? 0 : ws_notice_count((int) \$user['id'], \$ws_menu_rights)) + ws_direct_unread_count((int) \$user['id'])\n                + ((\$menu_chat !== null) ? (int) \$menu_chat['badge'] : 0);", $slot, 'the badge is the placed notices (cells included), the direct messages\' unread and the chat\'s');

	// The channel screen keeps the sum as the list does.
	$js = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace.js');
	pg_assert_false(strpos($js, 'BOOT.inbox') !== false, 'the channel screen no longer reads BOOT.inbox');
	pg_assert_contains('notices: BOOT.notices || 0', $js, 'the list gets the sum from the screen');
	pg_assert_same(2, substr_count($js, "BOOT.notices = Math.max(0, (BOOT.notices || 0) - (parseInt(item.notices, 10) || 0));\n                        item.notices = 0;"), 'a channel or a discussion opened lowers the sum at once');
	pg_assert_contains('tool_notices: BOOT.tool_notices || null', $js, 'the channel screen hands the cells\' counts to the list');
}

// A tools dock cell shows its notifications in the accent; a due count with
// no notification stays quiet, and the screen reader hears both.
function test_workspace_side_cell_shows_its_notifications()
{
	$side = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace_side.js');
	$cell = substr($side, strpos($side, 'function navCell(item, active, count, notices) {'));
	$cell = substr($cell, 0, strpos($cell, "\n        }\n"));

	pg_assert_contains("node.appendChild(el('span', 'ws-side-cell-count ws-side-cell-notice', noticed));", $cell, 'the notifications in the accent');
	pg_assert_contains("said.push(t('side_notices', noticed));", $cell);
	pg_assert_contains("if (!(notices > 0)) {\n                    node.appendChild(el('span', 'ws-side-cell-count', shown));", $cell, 'the due count only when no notification is shown');
	pg_assert_contains("node.setAttribute('aria-label', item.label + ', ' + said.join(', '));", $cell, 'both are said');
	pg_assert_false(strpos($side, 'ws-side-cell-due') !== false, 'the due count is no longer the accent');
	pg_assert_contains("noticed[item.key] || 0", $side, 'the dock hands each cell its count');

	// A screen that read its cell's lines lowers the cell and the sum.
	pg_assert_contains("if (typeof count === 'string') {\n                setCellNotices(count, cellCount, menuCount);", $side);
	pg_assert_contains('state.data.notices = sum;', $side);
	pg_assert_contains('paintRowBadge(sum + rowSum(now) - (now.notices || 0));', $side, 'the menu row follows, the direct messages and the chat kept');
	pg_assert_contains("if (!state.data) {\n            if ((typeof menuCount === 'number') && (menuCount >= 0)) {\n                paintRowBadge(menuCount);", $side, 'with the list not loaded, the row takes the menu\'s count');

	$actions = pg_test_function_source('ws_handle_action');

	pg_assert_same(5, substr_count($actions, "'menu_notices' => ws_notice_menu_count(\$viewer, \$cell)"), 'each answer that gives a cell\'s count gives the menu\'s');
	pg_assert_same(2, substr_count($actions, '+ ws_notice_cell_answer($viewer, '), 'the calendars too');
	pg_assert_contains('ws_notice_count(', pg_test_function_source('ws_notice_menu_count'));

	$sources = array(
		'workspace.js' => array("PGWsSide.notices('tasks', data.cell_notices, data.menu_notices)", "PGWsSide.notices('calendar', result.cell_notices, result.menu_notices)", "PGWsSide.notices('notes', data.cell_notices, data.menu_notices)"),
		'workspace_flow.js' => array("PGWsSide.notices('flows', data.cell_notices, data.menu_notices)"),
		'workspace_my_calendar.js' => array("PGWsSide.notices('my_calendar', result.cell_notices, result.menu_notices)"),
	);

	foreach ($sources as $file => $calls) {
		$code = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/' . $file);

		foreach ($calls as $call) {
			pg_assert_contains($call, $code, $file . ' answers its cell');
		}
	}

	$css = (string) pg_test_css_bundle_text('assets/css/backend.min.css');

	pg_assert_contains('.ws-menu-side .ws-side-cell-count.ws-side-cell-notice', $css);
	pg_assert_false(strpos($css, 'ws-side-cell-due') !== false);
}
