<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the screens an assistant names as links
 * (includes/workspace/assistant_talk_screens.php): the Workspace's sections
 * as the brief's block, the panel screens find_screen finds under the
 * reader's chip gates, the check that keeps a link only to a screen the
 * reader may open (a made-up panel address stays text), the link buttons
 * of the screens an answer links, and the wiring in the brief, the system
 * prompt, the tools and both answer roads.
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

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai.php');
require_once(__DIR__ . '/helpers/source_reader.php');

function assistant_screen_links_test_nav()
{
	return array(
		'head'  => array(array('key' => 'settings', 'label' => 'Workspace Settings', 'icon' => 'bi-sliders', 'url' => '/pg/settings.php#workspace')),
		'top'   => array(array('key' => 'home', 'label' => 'Today', 'icon' => 'bi-house', 'url' => '/pg/workspace.php?view=home')),
		'tools' => array(
			array('key' => 'tasks', 'label' => 'My Tasks', 'short' => 'Tasks', 'icon' => 'bi-check2-square', 'url' => '/pg/workspace_tasks.php'),
			array('key' => 'notes', 'label' => 'My Notes', 'short' => 'Notes', 'icon' => 'bi-journal-text', 'url' => '/pg/workspace_notes.php'),
			array('key' => 'data', 'label' => 'Data', 'icon' => 'bi-table', 'url' => '/pg/workspace_wtables.php'),
		),
		'more'  => array(),
	);
}

// The Workspace's sections: the address under the folder, the menu's label
// with its short name, one "label: address" a line in the block.
function test_assistant_screen_links_sections_block()
{
	$sections = ws_talk_screens_from_nav(assistant_screen_links_test_nav(), '/pg/');

	pg_assert_same(array('workspace.php?view=home', 'workspace_tasks.php', 'workspace_notes.php', 'workspace_wtables.php', 'settings.php#workspace'), array_keys($sections));
	pg_assert_same('My Notes (Notes)', $sections['workspace_notes.php']['label']);
	pg_assert_same('Data', $sections['workspace_wtables.php']['label'], 'no short name, the label alone');

	$text = ws_talk_screens_text($sections, 'https://example.com/pg/');
	pg_assert_contains("My Notes (Notes): https://example.com/pg/workspace_notes.php\n", $text);
	pg_assert_same(5, count(explode("\n", $text)), 'one line a section');
	pg_assert_same('', ws_talk_screens_text(array(), 'https://example.com/pg/'));
}

// The panel screens of the Ctrl+K list under the reader's chip gates: a
// screen whose gate is not theirs, and a header dialog, are none.
function test_assistant_screen_links_panel_gates()
{
	$screens = pg_panel_search_screens();
	$gate = pg_panel_search_chip_gates(array('role' => 3, 'folder_edit' => true));
	$mine = ws_talk_screens_from_panel($screens, $gate);

	pg_assert_true(isset($mine['view_pages.php']), 'a user with an edit folder opens Pages');
	pg_assert_false(isset($mine['view_orders.php']), 'but not Orders, without the store right');
	pg_assert_false(isset($mine['view_users.php']), 'nor Users');

	$all = ws_talk_screens_from_panel($screens, null);
	pg_assert_true(isset($all['view_orders.php']) && isset($all['view_users.php']), 'with no gate, every screen');

	foreach (array_keys($all) as $url) {
		pg_assert_true(substr($url, 0, 1) !== '#', 'no header dialog: ' . $url);
	}

	pg_assert_same('Pages', $all['view_pages.php']['english']);
}

// What helpers/assistant_screens_run.php gives for rows of the user table:
// a row of its own id for each, with no right but those in $rows.
function assistant_screen_links_test_run($rows)
{
	$sent = array();

	foreach (array_values($rows) as $index => $row) {
		$sent[] = $row + array(
			'user_id'                  => (string) ($index + 1),
			'user_role'                => '3',
			'user_disabled_at'         => '0',
			'user_create_pages'        => '0',
			'user_manage_visitors'     => 'no',
			'user_manage_forms'        => 'no',
			'user_manage_emails'       => 'no',
			'user_manage_ecommerce'    => 'no',
			'manage_ecommerce_reports' => '0',
			'user_manage_contacts'     => 'no',
			'user_manage_calendars'    => 'no',
		);
	}

	$output = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/assistant_screens_run.php') . ' ' . escapeshellarg(json_encode($sent)) . ' 2>&1');
	$parts = explode('@@RESULT@@', $output);
	$results = isset($parts[1]) ? json_decode($parts[1], true) : null;

	pg_assert_true(is_array($results), 'the helper answered: ' . $output);

	return is_array($results) ? array_combine(array_keys($rows), $results) : array();
}

// The panel screens of a talk are the ones the person's own Ctrl+K list
// offers: each role, and a basic user with one right at a time.
function test_assistant_screen_links_follow_the_persons_own_rights()
{
	$results = assistant_screen_links_test_run(array(
		'administrator' => array('user_role' => '0'),
		'designer'      => array('user_role' => '1'),
		'manager'       => array('user_role' => '2'),
		'basic'         => array(),
		'create pages'  => array('user_create_pages' => '1'),
		'visitors'      => array('user_manage_visitors' => 'yes'),
		'forms'         => array('user_manage_forms' => 'yes'),
		'emails'        => array('user_manage_emails' => 'yes'),
		'store'         => array('user_manage_ecommerce' => 'yes'),
		'reports'       => array('manage_ecommerce_reports' => '1'),
		'contacts'      => array('user_manage_contacts' => 'yes'),
		'calendars'     => array('user_manage_calendars' => 'yes'),
	));

	foreach ($results as $who => $result) {
		pg_assert_same($result['signed_in'], $result['offered'], $who . ': the screens of the signed-in person');
		pg_assert_same(array(), $result['warnings'], $who . ': no PHP warning');
	}

	pg_assert_true(in_array('view_menus.php', $results['designer']['offered'], true), 'a designer is offered the menus');
	pg_assert_false(in_array('view_menus.php', $results['manager']['offered'], true), 'a manager is not');
	pg_assert_true(in_array('view_users.php', $results['manager']['offered'], true), 'a manager is offered the users');
	pg_assert_false(in_array('view_users.php', $results['basic']['offered'], true), 'a basic user is not');

	foreach (array('create pages', 'visitors', 'forms', 'emails', 'store', 'reports', 'contacts', 'calendars') as $right) {
		pg_assert_true(count($results[$right]['offered']) > count($results['basic']['offered']), $right . ': the right opens its screens');
	}
}

// An account with no role stored, or a disabled one, is offered no screen.
function test_assistant_screen_links_no_role_opens_nothing()
{
	foreach (assistant_screen_links_test_run(array(
		'no role'  => array('user_role' => null),
		'disabled' => array('user_role' => '0', 'user_disabled_at' => '1700000000'),
	)) as $who => $result) {
		pg_assert_same(array(), $result['offered'], $who);
		pg_assert_same(array(), $result['warnings'], $who . ': no PHP warning');
	}
}

// find_screen: the screens holding most of the words, best first, in any
// letters of Turkish.
function test_assistant_screen_links_find()
{
	$screens = ws_talk_screens_from_nav(assistant_screen_links_test_nav(), '/pg/') + ws_talk_screens_from_panel(pg_panel_search_screens(), null);
	$found = ws_talk_screens_find($screens, 'notes', 'https://example.com/pg/');

	pg_assert_same(array('label' => 'My Notes (Notes)', 'address' => 'https://example.com/pg/workspace_notes.php'), $found[0]);

	$orders = ws_talk_screens_find($screens, 'Siparişler', 'https://example.com/pg/');
	pg_assert_same('https://example.com/pg/view_orders.php', $orders[0]['address'], 'Turkish letters folded to the search words');

	pg_assert_same(array(), ws_talk_screens_find($screens, 'zzqx', 'https://example.com/pg/'));
	pg_assert_true(count(ws_talk_screens_find($screens, 'a e i o', 'https://example.com/pg/')) <= WS_TALK_FIND_SCREENS, 'at most the limit');
	pg_assert_same(array('error' => 'words is empty: write the screen\'s name or what it is for.'), ws_talk_find_screen_run(array('id' => 0), array('words' => ' ')));
}

// The link check: only a screen the reader may open stays a link.
function test_assistant_screen_links_check()
{
	$base = 'https://example.com/pg/';
	$allowed = array('workspace_notes.php' => 'My Notes', 'visitors.php#speed' => 'Page Speed');
	$all = array('workspace_notes.php' => 'My Notes', 'view_users.php' => 'Users', 'visitors.php#speed' => 'Page Speed');
	$exists = function ($file) {
		return in_array($file, array('workspace_notes.php', 'view_users.php', 'view_order.php', 'visitors.php'), true);
	};
	$check = function ($text) use ($allowed, $all, $base, $exists) {
		return ws_talk_screen_links_check($text, $allowed, $all, $base, $exists);
	};

	$kept = $check('Use [Notes](https://example.com/pg/workspace_notes.php).');
	pg_assert_same('Use [Notes](https://example.com/pg/workspace_notes.php).', $kept['text']);
	pg_assert_same(array('workspace_notes.php'), $kept['links']);

	pg_assert_same('Open [Speed](https://example.com/pg/visitors.php#speed)', $check('Open [Speed](https://EXAMPLE.com/pg/visitors.php#speed)')['text'], 'host in any case, the full address kept');
	pg_assert_same('See [Notes](https://example.com/pg/workspace_notes.php)', $check('See [Notes](/pg/workspace_notes.php)')['text'], 'a relative link gets the full address');

	pg_assert_same('See Users.', $check('See [Users](https://example.com/pg/view_users.php).')['text'], 'a screen the reader may not open stays text');
	pg_assert_same('See Notes.', $check('See [Notes](https://example.com/pg/notes.php).')['text'], 'a made-up panel address stays text');
	pg_assert_same('Order [1042](https://example.com/pg/view_order.php?id=1042)', $check('Order [1042](https://example.com/pg/view_order.php?id=1042)')['text'], 'a record\'s address is not a screen: left as written');
	pg_assert_same('Ask [them](https://other.example/pg/view_users.php)', $check('Ask [them](https://other.example/pg/view_users.php)')['text'], 'another site: left as written');
	pg_assert_same('[a](/elsewhere/x)', $check('[a](/elsewhere/x)')['text'], 'a relative address outside the folder: left');
	pg_assert_same('See x', $check('See [x](https://example.com/pg/../config.php)')['text'], 'a path out of the folder stays text');

	pg_assert_same('Go to Users, or https://example.com/pg/workspace_notes.php.', $check('Go to https://example.com/pg/view_users.php, or https://example.com/pg/workspace_notes.php.')['text'], 'bare: a forbidden screen is its name, an allowed one stays');
	pg_assert_same('Try made.php now', $check('Try https://example.com/pg/made.php now')['text'], 'bare and made up: its address as plain words');
	pg_assert_same('Nothing to check.', $check('Nothing to check.')['text']);
}

// The buttons of the screens an answer links, after the reports, each
// once, never a screen the reader may not open.
function test_assistant_screen_links_buttons()
{
	$mine = array(
		'workspace_notes.php' => array('label' => 'My Notes (Notes)', 'name' => 'My Notes', 'icon' => 'bi-journal-text'),
		'view_orders.php'     => array('label' => 'Orders', 'icon' => ''),
	);
	$body = 'Take notes in [Notes](https://example.com/pg/workspace_notes.php) or [here](https://example.com/pg/workspace_notes.php); not [Users](https://example.com/pg/view_users.php). Also [Orders](https://example.com/pg/view_orders.php).';
	$named = ws_talk_screen_link_buttons($body, $mine, 'https://example.com/pg/', '/pg/');

	pg_assert_same(array(
		array('text' => 'My Notes', 'url' => '/pg/workspace_notes.php', 'icon' => 'bi-journal-text'),
		array('text' => 'Orders', 'url' => '/pg/view_orders.php', 'icon' => 'bi-box-arrow-up-right'),
	), $named);

	$links = ws_talk_link_buttons(array('visitors'), array(), array(), ws_talk_report_screens(), '/pg/', array_merge($named, array(array('text' => 'Again', 'url' => '/pg/visitors.php', 'icon' => 'x'))));
	pg_assert_same(array('Open visitors', 'My Notes', 'Orders'), array_column($links, 'text'), 'reports first, then the screens, each target once');
}

// A screen named in bold or in quotes and not linked is linked where it is
// named first, so its button follows as a report's does.
function test_assistant_screen_links_a_named_screen_is_linked()
{
	$mine = array(
		'workspace_notes.php' => array('label' => 'My Notes (Notes)', 'name' => 'My Notes', 'english' => 'notes', 'icon' => ''),
		'view_orders.php'     => array('label' => 'Siparişler', 'name' => 'Siparişler', 'english' => 'Orders', 'icon' => ''),
		'view_speed.php'      => array('label' => 'Sayfa Hızı', 'name' => 'Sayfa Hızı', 'english' => 'Page Speed', 'icon' => ''),
	);
	$name = function ($text) use ($mine) {
		return ws_talk_screens_named($text, $mine, 'https://example.com/pg/');
	};

	pg_assert_same('Open **[My Notes](https://example.com/pg/workspace_notes.php)**.', $name('Open **My Notes**.'));
	pg_assert_same('Bkz. “[Sayfa Hızı](https://example.com/pg/view_speed.php)”.', $name('Bkz. “Sayfa Hızı”.'));
	pg_assert_same('See "[page speed](https://example.com/pg/view_speed.php)" for it.', $name('See "page speed" for it.'), 'the English name too, in any case');
	pg_assert_same('**[Siparişler](https://example.com/pg/view_orders.php)** ekranında görürsün.', $name('**Siparişler** ekranında görürsün.'));
	pg_assert_same('It is on the **[Orders](https://example.com/pg/view_orders.php)** screen.', $name('It is on the **Orders** screen.'));
	pg_assert_same("**[My Notes](https://example.com/pg/workspace_notes.php)**, then **My Notes**.", $name('**My Notes**, then **My Notes**.'), 'once');

	$buttons = ws_talk_screen_link_buttons($name('**Siparişler** ekranını aç.'), $mine, 'https://example.com/pg/', '/pg/');
	pg_assert_same(array('/pg/view_orders.php'), array_column($buttons, 'url'), 'its button follows');
}

// One plain word in bold is a word, not a screen; code, a link and a screen
// that is linked already stay as they are, and so does a screen the person
// may not open.
function test_assistant_screen_links_a_word_is_no_screen()
{
	$mine = array(
		'view_orders.php' => array('label' => 'Orders', 'name' => 'Orders', 'english' => 'Orders', 'icon' => ''),
		'view_speed.php'  => array('label' => 'Page Speed', 'name' => 'Page Speed', 'english' => 'Page Speed', 'icon' => ''),
	);

	foreach (array(
		'**Orders**: 12, **Visitors**: 40',
		"**Orders**: 12\nThe home screen is slow.",
		'Type `**Page Speed**` here.',
		"```\n**Page Speed**\n```",
		'[**Page Speed**](https://example.com/a)',
		'[Speed](https://example.com/pg/view_speed.php) is “Page Speed”.',
		'You may not open the **Users and Roles** screen.',
		'**Page Speed is slow**',
		'Page Speed',
		'',
	) as $text) {
		pg_assert_same($text, ws_talk_screens_named($text, $mine, 'https://example.com/pg/'));
	}
}

// The brief, the rule, the tool and both answer roads.
function test_assistant_screen_links_wiring()
{
	pg_assert_contains('ws_talk_screens_parts($asker, $claude)', pg_test_function_source('ws_ai_briefing'), 'channels, discussions and talks are told the sections');
	pg_assert_contains('never make up an address', pg_test_function_source('ws_ai_system_prompt'));
	pg_assert_contains('find_screen', ws_ai_tool_names());
	pg_assert_contains('find_screen', ws_ai_tool_groups()['screen']['tools']);
	pg_assert_contains('ws_talk_find_screen_tool($tool)', pg_test_function_source('ws_ai_tools'));
	pg_assert_contains("case 'find_screen':", pg_test_function_source('ws_ai_tool_run'));
	pg_assert_contains('ws_talk_screen_links_keep(', pg_test_function_source('ws_ai_deliver'), 'Pinegrap AI\'s answers are checked');
	pg_assert_contains('ws_talk_screen_links_keep(', pg_test_function_source('ws_api_claude_answer'), 'and Claude\'s');
	pg_assert_contains('ws_talk_screen_link_buttons(', pg_test_function_source('ws_talk_extras'));
	pg_assert_contains('ws_talk_screens_named(', pg_test_function_source('ws_talk_screen_links_keep'), 'a screen named without a link gets one');
	pg_assert_same(lang('Searched'), ws_talk_work_label('find_screen'));

	$parts = implode("\n", array_slice(ws_talk_screens_parts(array('id' => 0), false), 0, 1));
	pg_assert_contains('Never say you do not know the site\'s address.', $parts);
	pg_assert_contains('find_screen', implode("\n", ws_talk_screens_parts(array('id' => 0), false)));
	pg_assert_contains('guide\'s panel topic', implode("\n", ws_talk_screens_parts(array('id' => 0), true)), 'Claude is pointed to the guide');
}
