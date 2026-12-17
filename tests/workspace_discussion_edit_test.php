<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a discussion's two drawers in workspace.js: "People in the
 * discussion" only shows, "Edit discussion" holds the name, the people
 * picker and the agents' settings, each part drawn only for whoever may
 * change it; the menu's items and the head's faces. The Node parts are
 * skipped where Node cannot run.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// The source of a file under pinegrap/.
function workspace_discussion_edit_test_source($path = 'assets/js/workspace.js')
{
	return str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $path));
}

// One "function name(" of workspace.js up to the closing brace at its own
// indent; '' when it is not there.
function workspace_discussion_edit_test_function($name)
{
	return preg_match('/\n    function ' . $name . '\([^)]*\) \{\n.*?\n    \}\n/s', workspace_discussion_edit_test_source(), $match) ? $match[0] : '';
}

// One "view.name = function" of the discussion panel up to its closing
// brace; '' when it is not there.
function workspace_discussion_edit_test_view($name)
{
	return preg_match('/\n        view\.' . $name . ' = function \([^)]*\) \{\n.*?\n        \};\n/s', workspace_discussion_edit_test_source(), $match) ? $match[0] : '';
}

// Runs a script with Node and answers what it printed as JSON; null without
// Node.
function workspace_discussion_edit_test_node($script)
{
	if (!function_exists('exec')) {
		return null;
	}

	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);

	if ($code !== 0) {
		return null;
	}

	$file = @tempnam(sys_get_temp_dir(), 'pgdiscussionjs');

	if ($file === false) {
		return null;
	}

	file_put_contents($file, $script);
	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);

	return ($code === 0) ? json_decode(implode("\n", $out), true) : null;
}

// The people who read the channel and are not in the discussion: everybody
// of a public channel, a private channel's members still on the team;
// nobody when the channel open beside it is another one.
function test_workspace_discussion_edit_outside()
{
	$outside = workspace_discussion_edit_test_function('discussionOutside');

	pg_assert_true($outside !== '', 'discussionOutside() is in workspace.js');

	$result = workspace_discussion_edit_test_node($outside . '
var people = [{ id: 1 }, { id: 2 }, { id: 3 }, { id: 4 }];
var discussion = { members: [{ id: 1 }], thread: { channel_id: 9 } };
console.log(JSON.stringify({
	publicChannel: discussionOutside(discussion, { id: 9, kind: "public" }, people),
	privateChannel: discussionOutside(discussion, { id: 9, kind: "private", members: [{ id: 1 }, { id: 3 }] }, people),
	offTeam: discussionOutside(discussion, { id: 9, kind: "private", members: [{ id: 1 }, { id: 3 }, { id: 7 }] }, people),
	another: discussionOutside(discussion, { id: 8, kind: "public" }, people),
	none: discussionOutside(discussion, null, people)
}));
');

	if ($result === null) {
		return;
	}

	pg_assert_same(array(2, 3, 4), $result['publicChannel'], 'a public channel: everybody not in it');
	pg_assert_same(array(3), $result['privateChannel'], 'a private channel: its members not in it');
	pg_assert_same(array(3), $result['offTeam'], 'a member off the team (disabled, taken out) is nobody to bring in');
	pg_assert_same(array(), $result['another'], 'another channel open beside it');
	pg_assert_same(array(), $result['none'], 'no channel open');
}

// Which parts "Edit discussion" draws: the name and the people for whoever
// may post in an open discussion (the people only with somebody left to
// bring in), the agents for whoever the server lets change them; a
// concluded discussion only the agents.
function test_workspace_discussion_edit_parts()
{
	$parts = workspace_discussion_edit_test_function('discussionEditParts');

	pg_assert_true($parts !== '', 'discussionEditParts() is in workspace.js');

	$result = workspace_discussion_edit_test_node($parts . '
console.log(JSON.stringify({
	poster: discussionEditParts({ can_post: true, agents_can_edit: true, thread: {} }, [5]),
	nobodyLeft: discussionEditParts({ can_post: true, agents_can_edit: true, thread: {} }, []),
	reader: discussionEditParts({ can_post: false, agents_can_edit: false, thread: {} }, [5]),
	concluded: discussionEditParts({ can_post: true, agents_can_edit: true, thread: { closed: 1 } }, [5]),
	guest: discussionEditParts({ can_post: true, agents_can_edit: true, guest: {}, thread: {} }, [])
}));
');

	if ($result === null) {
		return;
	}

	pg_assert_same(array('name' => true, 'people' => true, 'agents' => true, 'any' => true), $result['poster'], 'a poster in an open discussion');
	pg_assert_same(array('name' => true, 'people' => false, 'agents' => true, 'any' => true), $result['nobodyLeft'], 'nobody left to bring in');
	pg_assert_same(array('name' => false, 'people' => false, 'agents' => false, 'any' => false), $result['reader'], 'a reader who may not post');
	pg_assert_same(array('name' => false, 'people' => false, 'agents' => true, 'any' => true), $result['concluded'], 'a concluded discussion');
	pg_assert_same(array('name' => true, 'people' => false, 'agents' => false, 'any' => true), $result['guest'], 'a room with a guest offers no agent');
}

// "People in the discussion" only shows: no picker, no agents' settings, a
// "Bring people in" button and "Manage" that open "Edit discussion".
function test_workspace_discussion_people_only_shows()
{
	$people = workspace_discussion_edit_test_view('showPeople');

	pg_assert_true($people !== '', 'view.showPeople is in workspace.js');
	pg_assert_true(strpos($people, 'peoplePicker(') === false, 'no picker in People in the discussion');
	pg_assert_true(strpos($people, 'PGWsChannelAgents.mount(') === false, 'no agents\' settings in People in the discussion');
	pg_assert_true(strpos($people, 'ws_channel_members_add') === false, 'nothing is added from People in the discussion');
	pg_assert_true(strpos($people, "self.editDiscussion('people')") !== false, 'Bring people in opens Edit discussion at its people');
	pg_assert_true(strpos($people, "self.editDiscussion('agents')") !== false, 'Manage opens Edit discussion at its agents');
	pg_assert_true(strpos($people, "t('cm_manage')") !== false, 'Manage at the agents\' head');
}

// "Edit discussion" holds the name, the picker and the agents' settings.
function test_workspace_discussion_edit_drawer()
{
	$edit = workspace_discussion_edit_test_view('editDiscussion');

	pg_assert_true($edit !== '', 'view.editDiscussion is in workspace.js');
	pg_assert_true(strpos($edit, "offcanvas('ws-thread-edit', t('th_edit'))") !== false, 'its own drawer, titled Edit discussion');
	pg_assert_true(strpos($edit, 'discussionEditParts(') !== false, 'only the parts the viewer may change');
	pg_assert_true(strpos($edit, "api('ws_thread_rename'") !== false, 'the name saves as Rename did');
	pg_assert_true(strpos($edit, 'peoplePicker([], outside)') !== false, 'the people picker over the people outside');
	pg_assert_true(strpos($edit, "api('ws_channel_members_add'") !== false, 'people are brought in as before');
	pg_assert_true(strpos($edit, 'PGWsChannelAgents.mount(') !== false && strpos($edit, 'discussion: true') !== false, 'the agents\' settings, as a discussion\'s');
}

// The menu: "Edit discussion" first, "Rename" and its dialog gone.
function test_workspace_discussion_edit_menu()
{
	$menu = workspace_discussion_edit_test_view('threadMenu');
	$strings = workspace_discussion_edit_test_source('includes/workspace/threads.php');

	pg_assert_true($menu !== '', 'view.threadMenu is in workspace.js');
	pg_assert_true(strpos($menu, "t('th_rename')") === false, 'Rename left the menu');
	pg_assert_true(strpos($menu, "label: t('th_edit')") !== false, 'Edit discussion is in the menu');
	pg_assert_true(strpos($menu, "label: t('th_edit')") < strpos($menu, "label: t('th_add_people')"), 'Edit discussion comes first');
	pg_assert_true(strpos($menu, "self.editParts().people ? { icon: 'bi-person-plus', label: t('th_add_people')") !== false, 'Bring people in only while somebody is left to bring in');
	pg_assert_same('', workspace_discussion_edit_test_view('rename'), 'the rename dialog is deleted');
	pg_assert_true(strpos($strings, "'th_rename'") === false && strpos($strings, "'th_rename_title'") === false, 'the strings only it used are deleted');
	pg_assert_true(strpos($strings, "'th_edit'") !== false, 'Edit discussion has its string');
}

// The head's faces show the discussion's agents beside its people, as the
// channel's head does, and the server says who may change them.
function test_workspace_discussion_head_faces_agents()
{
	$source = workspace_discussion_edit_test_source();
	$detail = workspace_discussion_edit_test_source('includes/workspace/channels.php');

	pg_assert_true((bool) preg_match("/t\\('th_people'\\)\\);\n\\s*memberFaces\\(faces, channel, true\\);/", $source), 'the discussion head draws its faces with memberFaces()');
	pg_assert_true(strpos($detail, "\$brief['agents_can_edit'] = ") !== false, 'the channel detail says who may change its agents');
}
