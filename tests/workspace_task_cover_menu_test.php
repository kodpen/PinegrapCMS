<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A task's cover and labels from the task menu and the Board card's "⋯":
 * the pure parts of assets/js/workspace_task_cover.js run in Node (which
 * row reads how, which pictures the cover box lists, the toast's words),
 * and the places that hand the menu what it needs.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// Runs `$code` in Node with window.PGWsTaskCover loaded as C; its `out`
// comes back decoded. Null when Node cannot run.
function workspace_task_cover_node($code)
{
	if (!function_exists('exec')) {
		return null;
	}

	$out = array();
	$status = 1;
	@exec('node --version 2>&1', $out, $status);

	if ($status !== 0) {
		return null;
	}

	$script = "var window = {};\n"
		. file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/workspace_task_cover.js') . "\n"
		. "var C = window.PGWsTaskCover, out = null;\n"
		. "var t = function (key, a) { return key + (a !== undefined ? '(' + a + ')' : ''); };\n"
		. $code . "\n"
		. 'console.log(JSON.stringify(out));';

	$file = @tempnam(sys_get_temp_dir(), 'pgcv');

	if ($file === false) {
		return null;
	}

	file_put_contents($file, $script);
	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $status);
	@unlink($file);

	pg_assert_same(0, $status, 'the Node script runs: ' . implode("\n", array_slice($out, 0, 8)));

	return json_decode(implode("\n", $out), true);
}

function test_workspace_task_cover_menu_rows()
{
	$out = workspace_task_cover_node("out = [C.rows({ id: 1, can_edit: true }), C.rows({ id: 1, can_edit: true, cover: '/thumb.jpg' }), C.rows({ id: 1, can_edit: false, cover: '/thumb.jpg' }), C.rows({ id: 1 }), C.rows(null)];");

	if ($out === null) {
		return;
	}

	$add = array(
		array('key' => 'cover', 'icon' => 'bi-image', 'label' => 'cv_select'),
		array('key' => 'labels', 'icon' => 'bi-tag', 'label' => 'cv_labels'),
	);
	$change = $add;
	$change[0]['label'] = 'cv_change';

	pg_assert_same($add, $out[0], 'a task the reader may change: "Select a cover…" then "Labels…"');
	pg_assert_same($change, $out[1], 'a card that shows a cover: the row reads "Change the cover…"');
	pg_assert_same(array(), $out[2], 'a task the reader may not change gets neither row');
	pg_assert_same(array(), $out[3], 'a task that does not say it may be changed gets neither row');
	pg_assert_same(array(), $out[4], 'no task, no rows');
}

function test_workspace_task_cover_box_tiles()
{
	$code = "var files = [\n"
		. "  { id: 1, name: 'a.pdf', picture: false, url: '/f/1' },\n"
		. "  { id: 2, name: 'b.jpg', picture: true, thumb: '/t/2', url: '/f/2' },\n"
		. "  { id: 3, name: 'c.png', picture: true, url: '/f/3', cover: true },\n"
		. "  { id: 4, name: 'd.webp', picture: true }\n"
		. "];\n"
		. "var many = [];\n"
		. "for (var i = 1; i <= 11; i++) { many.push({ id: i, name: i + '.jpg', picture: true, thumb: '/t/' + i }); }\n"
		. "out = [C.tiles(files), C.tiles(many).tiles.length, C.tiles(many).rest, C.tiles(many).none, C.tiles([]), C.tiles(null).none];";
	$out = workspace_task_cover_node($code);

	if ($out === null) {
		return;
	}

	pg_assert_same(array(
		'tiles' => array(
			array('id' => 2, 'name' => 'b.jpg', 'src' => '/t/2', 'on' => false),
			array('id' => 3, 'name' => 'c.png', 'src' => '/f/3', 'on' => true),
		),
		'rest'  => 0,
		'cover' => 3,
		'none'  => false,
	), $out[0], 'only pictures that can be shown, in the drawer\'s order, the cover shown marked; its copy, else the file');
	pg_assert_same(9, $out[1], 'nine tiles at most');
	pg_assert_same(2, $out[2], 'the rest are counted, reached in the drawer');
	pg_assert_same(true, $out[3], 'no picture marked as the cover: "No cover" wears the tick');
	pg_assert_same(array('tiles' => array(), 'rest' => 0, 'cover' => 0, 'none' => true), $out[4], 'a task with no picture lists none');
	pg_assert_same(true, $out[5], 'no files at all: no cover');
}

function test_workspace_task_cover_toast_words()
{
	$out = workspace_task_cover_node("out = [C.toastText(t, 'added', 'T-139', false), C.toastText(t, 'changed', 'T-139', false), C.toastText(t, 'removed', 'T-139', false), C.toastText(t, 'added', 'T-139', true), C.toastText(t, 'removed', 'T-139', true)];");

	if ($out === null) {
		return;
	}

	pg_assert_same(array(
		'cv_added(T-139)',
		'cv_changed',
		'cv_removed',
		'cv_added(T-139) cv_hidden',
		'cv_removed',
	), $out, 'added names the task; changed and removed do not; hidden covers add where to show them, but not to a removal');
}

// The cover row's own menu: "Add" always, "Select" while there is
// something to select from (the task's files, a count not known, or the
// file manager).
function test_workspace_task_cover_menu_choices()
{
	$out = workspace_task_cover_node("out = [C.choices({ files_count: 2 }, false), C.choices({ files_count: 0 }, true), C.choices({ files_count: 0 }, false), C.choices({}, false)];");

	if ($out === null) {
		return;
	}

	$add = array('key' => 'add', 'icon' => 'bi-upload', 'label' => 'cv_choice_add');
	$select = array('key' => 'select', 'icon' => 'bi-images', 'label' => 'cv_choice_select');

	pg_assert_same(array($add, $select), $out[0], 'a task with files: Add and Select');
	pg_assert_same(array($add, $select), $out[1], 'no files but the file manager: Add and Select');
	pg_assert_same(array($add), $out[2], 'no files and no file manager: only Add');
	pg_assert_same(array($add, $select), $out[3], 'a count not known: Select stays');
}

// What Select opens: the task's pictures box, else the file manager's
// picker, else nothing to choose from.
function test_workspace_task_cover_select_plan()
{
	$code = "var pics = [{ id: 2, name: 'b.jpg', picture: true, thumb: '/t/2' }];\n"
		. "var docs = [{ id: 1, name: 'a.pdf', picture: false, url: '/f/1' }];\n"
		. "out = [C.selectPlan(pics, true), C.selectPlan(pics, false), C.selectPlan(docs, true), C.selectPlan(docs, false), C.selectPlan(null, true)];";
	$out = workspace_task_cover_node($code);

	if ($out === null) {
		return;
	}

	pg_assert_same(array('box', 'box', 'picker', 'none', 'picker'), $out, 'pictures open the box; none go to the file manager when it is here');
}

// "Select" reaches the file manager the way the paperclip does: the one
// picker's channel_file kind and ws_library_attach, whose answer names the
// copy so it can be tagged and chosen.
function test_workspace_task_cover_from_file_manager()
{
	$cover = file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/workspace_task_cover.js');
	$actions = file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/actions.php');
	$case = substr($actions, (int) strpos($actions, "case 'ws_library_attach':"), 3000);

	pg_assert_true(strpos($cover, "kind: 'channel_file'") !== false, 'the picker opens with the paperclip\'s kind');
	pg_assert_true(strpos($cover, "h.api('ws_library_attach'") !== false, 'the picked file is posted as the paperclip posts it');
	pg_assert_true(strpos($cover, "'ws-cv-tile ws-cv-upload'") === false, 'the box no longer uploads: "Add" does');
	pg_assert_true(strpos($case, "'file_id'    => (int) (\$result['file_id'] ?? 0)") !== false, 'ws_library_attach answers with the copy\'s id');
}

function test_workspace_task_cover_pictures_by_name()
{
	$out = workspace_task_cover_node("out = ['a.JPG', 'b.jpeg', 'c.png', 'd.gif', 'e.webp', 'f.avif', 'g.svg', 'h.pdf', 'jpg', ''].map(C.isPicture);");

	if ($out === null) {
		return;
	}

	pg_assert_same(array(true, true, true, true, true, true, false, false, false, false), $out, 'the pictures ws_task_file_is_picture() takes; SVG is not one');
}

// The words the rows, the box and the toast use are sent with the screen.
function test_workspace_task_cover_menu_words_sent()
{
	$screen = file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/screen.php');

	foreach (array('cv_select', 'cv_choice_add', 'cv_choice_select', 'cv_no_pictures', 'cv_change', 'cv_labels', 'cv_title', 'cv_none', 'cv_rest', 'cv_added', 'cv_changed', 'cv_removed', 'cv_hidden', 'cv_not_picture', 'cv_more') as $key) {
		pg_assert_true(strpos($screen, "'" . $key . "'") !== false, $key . ' is among the screen\'s words');
	}

	$library = file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/library.php');

	pg_assert_true(strpos($screen, 'ws_library_js_strings()') !== false && strpos($library, "'lib_from_manager'") !== false, '"From the file manager" is the paperclip\'s own word, sent with every screen');
}

// The menu gets the rows from the module; the board card and My Tasks'
// Board hand it what it needs; the drawer's own "⋯" leaves them out.
function test_workspace_task_cover_menu_places()
{
	$main = file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/workspace.js');
	$board = file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/workspace_board_channel.js');
	$mine = file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/workspace_my_tasks.js');
	$read = file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/workspace_task_read.js');
	$list = file_get_contents(PG_FUNCTIONS_DIR . '/includes/asset_lists/js/workspace.txt');

	pg_assert_true(strpos($main, 'PGWsTaskCover.rows(') !== false, 'taskMenu() takes its two rows from PGWsTaskCover.rows()');
	pg_assert_true(strpos($board, 'ws-cb-more') !== false, 'the Board card draws its "⋯"');
	pg_assert_true((strpos($board, 'PGWsMyTasks.parts.menuTask(item)') !== false) && (strpos($mine, 'can_edit: item.can_edit') !== false), 'the Board card hands the menu whether the task may be changed');
	pg_assert_true(strpos($read, 'noEase') !== false, 'the drawer\'s "⋯" leaves the two rows out');
	pg_assert_true(strpos($list, 'assets/js/workspace_task_cover.js') !== false, 'the module is in the Workspace bundle');
}

// A file dropped on a Board card (BE2): only files from the computer, never
// a card being moved.
function test_workspace_task_cover_drop_takes_files_only()
{
	$out = workspace_task_cover_node("out = [C.dropTakes(['Files'], false), C.dropTakes(['text/plain', 'Files'], false), C.dropTakes(['text/plain'], false), C.dropTakes(['Files'], true), C.dropTakes([], false), C.dropTakes(null, false), C.dropTakes({ length: 1, 0: 'Files', contains: function (x) { return x === 'Files'; } }, false)];");

	if ($out === null) {
		return;
	}

	pg_assert_same(array(true, true, false, false, false, false, true), $out, 'files from the computer are taken; text, a card being moved and nothing are not; a DOMStringList is read too');
}

function test_workspace_task_cover_drop_cards()
{
	$code = "var task = { kind: 'task', can_edit: true };\n"
		. "var board = { can_post: true, source: false, phone: false };\n"
		. "out = [\n"
		. "  C.dropCard(task, board),\n"
		. "  C.dropCard({ kind: 'task', can_edit: false }, board),\n"
		. "  C.dropCard(task, { can_post: false, source: false, phone: false }),\n"
		. "  C.dropCard({ kind: 'row', can_edit: true }, board),\n"
		. "  C.dropCard(task, { can_post: true, source: true, phone: false }),\n"
		. "  C.dropCard(task, { can_post: true, source: false, phone: true }),\n"
		. "  C.dropCard(task, { can_post: true, source: false, phone: false, busy: true }),\n"
		. "  C.dropCard(null, board)\n"
		. "];";
	$out = workspace_task_cover_node($code);

	if ($out === null) {
		return;
	}

	pg_assert_same(array(true, false, false, false, false, false, false, false), $out, 'a task card the reader may change in a channel they may write to; not a row card, a source board, a phone or a card still uploading');
}

function test_workspace_task_cover_drop_plan()
{
	$code = "out = [\n"
		. "  C.dropPlan([{ name: 'a.pdf' }, { name: 'b.JPG' }, { name: 'c.png' }]),\n"
		. "  C.dropPlan([{ name: 'a.pdf' }, { name: 'b.svg' }]),\n"
		. "  C.dropPlan([]),\n"
		. "  C.dragPicture([{ kind: 'file', type: 'application/pdf' }, { kind: 'file', type: 'image/png' }]),\n"
		. "  C.dragPicture([{ kind: 'file', type: 'image/svg+xml' }, { kind: 'string', type: 'image/png' }]),\n"
		. "  C.dragPicture(null)\n"
		. "];";
	$out = workspace_task_cover_node($code);

	if ($out === null) {
		return;
	}

	pg_assert_same(array('cover' => 1, 'pictures' => 2), $out[0], 'every file is added; the first picture becomes the cover');
	pg_assert_same(array('cover' => -1, 'pictures' => 0), $out[1], 'no picture (SVG is not one): the cover stays');
	pg_assert_same(array('cover' => -1, 'pictures' => 0), $out[2], 'nothing dropped');
	pg_assert_same(true, $out[3], 'a picture among the dragged files shows the cover place');
	pg_assert_same(false, $out[4], 'an SVG or a dragged string shows the foot line instead');
	pg_assert_same(false, $out[5], 'nothing known of the drag');
}

// "Undo" stores the value the task held before the drop, whatever it was:
// a chosen picture, 0 (the first picture shown) or -1 (none).
function test_workspace_task_cover_drop_undo()
{
	$out = workspace_task_cover_node("out = [C.undoValue({ cover_file_id: 12 }), C.undoValue({ cover_file_id: 0 }), C.undoValue({ cover_file_id: -1 }), C.undoValue({}), C.undoValue(null), C.undoValue({ cover_file_id: '7' })];");

	if ($out === null) {
		return;
	}

	pg_assert_same(array(12, 0, -1, 0, 0, 7), $out, 'the stored choice comes back as it was; unknown reads as 0');
}

// The task read before the drop says what its card showed: with no cover
// shown, 0 would show the dropped picture as the first one, so Undo hides
// it; a stored picture no longer tagged comes back as the first picture.
function test_workspace_task_cover_drop_undo_shown()
{
	$out = workspace_task_cover_node("out = [C.undoValue({ cover_file_id: 0, cover: null }), C.undoValue({ cover_file_id: 0, cover: { file_id: 5, chosen: false } }), C.undoValue({ cover_file_id: 9, cover: { file_id: 9, chosen: true } }), C.undoValue({ cover_file_id: 9, cover: { file_id: 5, chosen: false } }), C.undoValue({ cover_file_id: 9, cover: null }), C.undoValue({ cover_file_id: -1, cover: null })];");

	if ($out === null) {
		return;
	}

	pg_assert_same(array(-1, 0, 9, 0, -1, -1), $out, 'Undo puts back what the card showed before the drop');
}

function test_workspace_task_cover_drop_toast_words()
{
	$out = workspace_task_cover_node("out = [C.toastText(t, 'file', 'T-139', false), C.toastText(t, 'files', 'T-139', false), C.toastText(t, 'file', 'T-139', true), C.toastText(t, 'added', 'T-139', false)];");

	if ($out === null) {
		return;
	}

	pg_assert_same(array(
		'cv_file_added(T-139)',
		'cv_files_added(T-139)',
		'cv_file_added(T-139)',
		'cv_added(T-139)',
	), $out, 'a file that is not a picture names the task; hidden covers do not matter to it; a picture says "Cover added to T-139"');
}

// The words of the drop are sent with the screen; the board takes the drop
// only through the module, and the panel action can put a choice back.
function test_workspace_task_cover_drop_places()
{
	$screen = file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/screen.php');
	$board = file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/workspace_board_channel.js');
	$actions = file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/actions.php');

	foreach (array('cv_drop_cover', 'cv_drop_file', 'cv_file_added', 'cv_files_added', 'cv_undo') as $key) {
		pg_assert_true(strpos($screen, "'" . $key . "'") !== false, $key . ' is among the screen\'s words');
	}

	pg_assert_true(strpos($board, 'PGWsTaskCover.dropTakes(') !== false, 'the board asks the module which drags it takes');
	pg_assert_true(strpos($board, 'PGWsTaskCover.dropCard(') !== false, 'the board asks the module which cards take a drop');
	pg_assert_true(strpos($board, 'PGWsTaskCover.drop(') !== false, 'the board hands the drop to the module');
	pg_assert_true(strpos($actions, "request['restore']") !== false, 'ws_task_cover can put back the value a task held');
}

// One refused file of a drop: the files sent before it are still tagged on
// the task (they are posted in the channel already) and the refusal is
// said with the file's name.
function test_workspace_task_cover_drop_one_refused()
{
	$out = workspace_task_cover_node(
		"var saved = [], toasts = [], fails = [];\n"
		. "var h = { t: t, boot: function () { return { upload: { max: 0 } }; },\n"
		. "  apiUpload: function (action, data, file) { return { done: (file.name === 'bad.exe') ? Promise.reject(new Error('refused')) : Promise.resolve({ file_id: 11 }) }; },\n"
		. "  api: function (action, data) {\n"
		. "    if (action === 'ws_task_get') { return Promise.resolve({ task: { id: 3, channel: { id: 1 }, description: 'Hi', files: [], cover: null, cover_file_id: 0 } }); }\n"
		. "    saved.push(data); return Promise.resolve({});\n"
		. "  },\n"
		. "  toast: function (text) { toasts.push(text); }, fail: function (error) { fails.push(error.message); } };\n"
		. "var view = { start: function () {}, progress: function () {}, end: function () {} };\n"
		. "var print = console.log; console.log = function () {};\n"
		. "C.drop(h, { id: 3, number: 'G-3' }, [{ name: 'a.pdf', size: 1 }, { name: 'bad.exe', size: 1 }], view, function () {});\n"
		. "setTimeout(function () { print(JSON.stringify({ saved: saved, toasts: toasts, fails: fails })); }, 50);"
	);

	if ($out === null) {
		return;
	}

	pg_assert_same(array(array('task_id' => 3, 'add_files' => array(11), 'force' => 0)), $out['saved'], 'the file sent before the refused one is tagged on the task');
	pg_assert_same(array('cv_file_added(G-3)'), $out['toasts'], 'the toast names the file added');
	pg_assert_same(array('bad.exe: refused'), $out['fails'], 'the refusal is said with the file\'s name');
}

// The description may be changed by somebody else while a file is on its
// way: the save names only the new files, and the store puts their tags at
// the end of the description as it stands then.
function test_workspace_task_cover_adds_files_by_id()
{
	$cover = file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/workspace_task_cover.js');
	$read = file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/workspace_task_read.js');
	$actions = file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/actions.php');
	$upload = substr($read, (int) strpos($read, 'function uploadFile('), 3000);

	pg_assert_true(strpos($cover, 'current.description') === false, 'no description read before the upload is sent back');
	pg_assert_true(strpos($upload, 'task.description') === false, 'the task page sends none either');
	pg_assert_true(strpos($upload, 'PGWsTaskCover.tag(') !== false, 'the task page tags as the card does');
	pg_assert_true(strpos($actions, "ws_task_files_tagged(\$current['description'], \$request['add_files'])") !== false, 'ws_task_save tags the description as it is stored');
}

// A choice is stored as it was made: when somebody changed the cover since
// the box or the menu was drawn, "No cover" still leaves none and a pressed
// picture is still the cover, never the other way round.
function test_workspace_task_cover_choice_is_stored_as_made()
{
	$out = workspace_task_cover_node(
		"out = [C.choice(3, 12), C.choice(3, -1)];"
	);

	if ($out !== null) {
		pg_assert_same(array(
			array('task_id' => 3, 'file_id' => 12, 'restore' => 1),
			array('task_id' => 3, 'file_id' => -1, 'restore' => 1),
		), $out, 'the value itself, not a press the store turns round');
	}

	$cover = file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/workspace_task_cover.js');
	$read = file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/workspace_task_read.js');

	pg_assert_same(0, substr_count($cover, "h.api('ws_task_cover', {"), 'the box, a new picture and Undo all send the value');
	pg_assert_true(strpos($cover, "write(h, task, -1, 'removed', changed)") !== false, '"No cover" stores none');
	pg_assert_true(strpos($read, "PGWsTaskCover.choice(task.id, file.cover ? -1 : file.id)") !== false, 'so does "Use as cover" on the task page');
}
