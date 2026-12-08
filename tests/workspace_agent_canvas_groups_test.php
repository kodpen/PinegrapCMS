<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for an agent's group and ungroup operations on a canvas
 * (includes/workspace/canvas_groups.php through ws_canvas_edit_apply()),
 * the scenes renamed and moved, grp in the read, the slides of a canvas
 * saved as a .pptx, and the same group steps run through the image
 * editor's model (pg_image_editor_model.js) in Node giving the same
 * layers. The Node part is skipped where Node cannot run.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_edit.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_ai.php');

if (!defined('PG_API_ENTRY')) {
	define('PG_API_ENTRY', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api_canvas.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_save.php');

function workspace_canvas_groups_doc()
{
	$layers = array();

	foreach (array('a', 'b', 'c', 'd', 'e') as $i => $id) {
		$layers[] = array('id' => $id, 'type' => 'rect', 'x' => 10 * $i, 'y' => 10, 'w' => 20, 'h' => 20);
	}

	$layers[3]['name'] = 'badge';

	return array('v' => 1, 'artboard' => array('width' => 400, 'height' => 300, 'background' => '#ffffff'), 'layers' => $layers);
}

function workspace_canvas_groups_ids($doc)
{
	return array_map(function ($layer) {
		return $layer['id'] . ':' . implode('/', $layer['grp'] ?? array());
	}, $doc['layers']);
}

function test_workspace_canvas_groups_group_and_ungroup()
{
	$made = ws_canvas_edit_apply(workspace_canvas_groups_doc(), array(
		array('op' => 'group', 'members' => array('a', 'c')),
	));
	pg_assert_same('', $made['error'], 'two layers group');
	pg_assert_same(array('b:', 'a:g1', 'c:g1', 'd:', 'e:'), workspace_canvas_groups_ids($made['doc']), 'members gathered where the topmost lies');

	$made = ws_canvas_edit_apply($made['doc'], array(
		array('op' => 'group', 'members' => array('a', 'badge')),
	));
	pg_assert_same(array('b:', 'a:g2/g1', 'c:g2/g1', 'd:g2', 'e:'), workspace_canvas_groups_ids($made['doc']), 'a member picks its whole group as one item; the new group is outer, named by a layer name too');

	$made = ws_canvas_edit_apply($made['doc'], array(array('op' => 'ungroup', 'group' => 'g2')));
	pg_assert_same(array('b:', 'a:g1', 'c:g1', 'd:', 'e:'), workspace_canvas_groups_ids($made['doc']), 'ungroup keeps the groups inside');

	$made = ws_canvas_edit_apply($made['doc'], array(array('op' => 'remove', 'layer' => 'c')));
	pg_assert_same(array('b:', 'a:', 'd:', 'e:'), workspace_canvas_groups_ids($made['doc']), 'a group of one layer ends after a remove');
}

function test_workspace_canvas_groups_order_keeps_members_together()
{
	$made = ws_canvas_edit_apply(workspace_canvas_groups_doc(), array(
		array('op' => 'group', 'members' => array('a', 'b')),
		array('op' => 'order', 'layer' => 'a', 'to' => 'back'),
		array('op' => 'order', 'layer' => 'e', 'to' => 'below', 'target' => 'b'),
	));
	pg_assert_same('', $made['error'], 'ordered');
	// e put between a and b is gathered out of the group, below it.
	pg_assert_same(array('e:', 'a:g1', 'b:g1', 'c:', 'd:'), workspace_canvas_groups_ids($made['doc']), 'the members lie next to each other');
}

function test_workspace_canvas_groups_refusals()
{
	$doc = workspace_canvas_groups_doc();
	$doc['layers'][4]['locked'] = true;

	$cases = array(
		array(array('op' => 'group', 'members' => array('a')), 'group'),
		array(array('op' => 'group', 'members' => 'a'), 'group'),
		array(array('op' => 'group', 'members' => array('a', 'zz')), 'layer'),
		array(array('op' => 'group', 'members' => array('a', 'a')), 'group'),
		array(array('op' => 'group', 'members' => array('a', 'e')), 'locked'),
		array(array('op' => 'ungroup', 'group' => 'g9'), 'group'),
		array(array('op' => 'ungroup'), 'group'),
	);

	foreach ($cases as $case) {
		pg_assert_same($case[1], ws_canvas_edit_apply($doc, array($case[0]))['error'], json_encode($case[0]));
	}

	$grouped = ws_canvas_edit_apply(workspace_canvas_groups_doc(), array(array('op' => 'group', 'members' => array('a', 'b'))))['doc'];
	pg_assert_same('group', ws_canvas_edit_apply($grouped, array(array('op' => 'group', 'members' => array('a', 'b'))))['error'], 'a whole group alone is one item');
	pg_assert_true(strpos(ws_canvas_edit_error_text('group'), 'members') !== false, 'the refusal says what group takes');
}

function test_workspace_canvas_groups_refuse_a_locked_layer_its_group_brings()
{
	// a and e are one group, e locked: grouping a with b takes the whole
	// group, e too, so it is refused as a locked member is.
	$doc = ws_canvas_edit_apply(workspace_canvas_groups_doc(), array(array('op' => 'group', 'members' => array('a', 'e'))))['doc'];
	$doc['layers'][4]['locked'] = true;
	pg_assert_same('e', $doc['layers'][4]['id'], 'e is the locked member');

	$made = ws_canvas_edit_apply($doc, array(array('op' => 'group', 'members' => array('a', 'b'))));
	pg_assert_same('locked', $made['error'], 'a locked layer its group brings is refused');

	// A group the locked layer is not in still groups.
	$made = ws_canvas_edit_apply($doc, array(array('op' => 'group', 'members' => array('b', 'c'))));
	pg_assert_same('', $made['error'], 'layers beside it group');
}

function test_workspace_canvas_groups_new_id_over_scenes()
{
	$doc = workspace_canvas_groups_doc();
	$doc['scenes'] = array(array('id' => 's1', 'name' => ''), array('id' => 's2', 'name' => '', 'layers' => array(array('id' => 'z', 'type' => 'rect', 'grp' => array('g1')), array('id' => 'y', 'type' => 'rect', 'grp' => array('g1')))));
	$doc['scene'] = 's1';
	pg_assert_same('g2', ws_canvas_group_new_id($doc), 'ids are unique over every scene');
}

function test_workspace_canvas_groups_tidy_drops_a_lone_groups_look()
{
	$layers = array(
		array('id' => 'a', 'type' => 'rect', 'grp' => array('g1'), 'gfx' => array('g1' => array('opacity' => 0.5))),
		array('id' => 'b', 'type' => 'rect'),
	);
	pg_assert_same(array(array('id' => 'a', 'type' => 'rect'), array('id' => 'b', 'type' => 'rect')), ws_canvas_group_tidy($layers), 'the group and its look go');
}

function test_workspace_canvas_groups_match_the_editors_model()
{
	if (!function_exists('exec')) {
		return;
	}

	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);

	if ($code !== 0) {
		return;
	}

	$made = ws_canvas_edit_apply(workspace_canvas_groups_doc(), array(
		array('op' => 'group', 'members' => array('a', 'c')),
		array('op' => 'group', 'members' => array('e', 'b')),
		array('op' => 'group', 'members' => array('a', 'b')),
		array('op' => 'group', 'members' => array('c', 'd')),
		array('op' => 'ungroup', 'group' => 'g1'),
	));
	pg_assert_same('', $made['error'], 'the server\'s steps apply');

	$script = 'var M = require(' . json_encode(PG_FUNCTIONS_DIR . '/assets/js/pg_image_editor_model.js') . ');' . "\n"
		. 'var doc = ' . json_encode(workspace_canvas_groups_doc()) . ';' . "\n"
		. 'function group(ids) { doc.layers = M.groupMake(doc.layers, ids, M.groupNewId(doc)); }' . "\n"
		. 'group(["a", "c"]); group(["e", "b"]); group(["a", "b"]); group(["c", "d"]);' . "\n"
		. 'doc.layers = M.groupBreak(doc.layers, "g1");' . "\n"
		. 'console.log(JSON.stringify(doc.layers));';

	$file = @tempnam(sys_get_temp_dir(), 'pggroups');

	if ($file === false) {
		return;
	}

	file_put_contents($file, $script);
	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);

	pg_assert_same(0, $code, 'the model ran: ' . implode("\n", array_slice($out, 0, 8)));
	pg_assert_same(json_decode(implode("\n", $out), true), $made['doc']['layers'], 'the editor\'s model makes the same layers');
}

function test_workspace_canvas_scenes_rename_and_move()
{
	$made = ws_canvas_edit_apply(workspace_canvas_groups_doc(), array(
		array('op' => 'scene', 'action' => 'add'),
		array('op' => 'scene', 'action' => 'add'),
		array('op' => 'scene', 'action' => 'rename', 'name' => ' Close '),
		array('op' => 'scene', 'action' => 'rename', 'scene' => 's1', 'name' => 'Intro'),
		array('op' => 'scene', 'action' => 'move', 'scene' => 'Close', 'position' => 1),
	));
	pg_assert_same('', $made['error'], 'renamed and moved');
	pg_assert_same(array('s3', 's1', 's2'), array_column($made['doc']['scenes'], 'id'), 'the scene moved first');
	pg_assert_same(array('Close', 'Intro', ''), array_column($made['doc']['scenes'], 'name'), 'names trimmed');
	pg_assert_same('s3', $made['doc']['scene'], 'the open scene stays open');

	$doc = $made['doc'];
	$refused = array(
		array('op' => 'scene', 'action' => 'rename', 'name' => 'Intro'),
		array('op' => 'scene', 'action' => 'rename', 'name' => 's2'),
		array('op' => 'scene', 'action' => 'rename', 'name' => str_repeat('x', 81)),
		array('op' => 'scene', 'action' => 'rename'),
		array('op' => 'scene', 'action' => 'move', 'position' => 4),
		array('op' => 'scene', 'action' => 'move', 'position' => 0),
		array('op' => 'scene', 'action' => 'move'),
	);

	foreach ($refused as $op) {
		pg_assert_same('scene', ws_canvas_edit_apply($doc, array($op))['error'], json_encode($op));
	}

	pg_assert_same(array('', 'Intro', ''), array_column(ws_canvas_edit_apply($doc, array(array('op' => 'scene', 'action' => 'rename', 'name' => '')))['doc']['scenes'], 'name'), 'an empty name clears it');
	pg_assert_same('scene', ws_canvas_edit_apply(workspace_canvas_groups_doc(), array(array('op' => 'scene', 'action' => 'rename', 'name' => 'A')))['error'], 'one scene has none to rename');
	pg_assert_same('scene', ws_canvas_edit_apply(workspace_canvas_groups_doc(), array(array('op' => 'scene', 'action' => 'move', 'position' => 1)))['error'], 'nor to move');
}

function test_workspace_canvas_groups_rows_and_read()
{
	$routes = array_column(ws_canvas_api_routes(), null, 'id');
	$operations = array_column($routes['workspace.messages.canvas.edit']['params'], null, 'name')['operations'];

	foreach (array('members', 'group', 'position') as $field) {
		pg_assert_true(isset($operations['of'][$field]), 'an operation takes ' . $field);
	}

	foreach (array('group (members', 'ungroup (group', 'rename (name', 'move (position') as $word) {
		pg_assert_true(strpos($operations['description'], $word) !== false, 'the edit route names ' . $word);
	}

	$tools = ws_canvas_ai_tools(function ($name, $description) {
		return array('name' => $name, 'description' => $description);
	});

	foreach (array('group (members', 'ungroup (group', 'rename with name', 'move with position') as $word) {
		pg_assert_true(strpos($tools[2]['description'], $word) !== false, 'edit_canvas names ' . $word);
	}

	pg_assert_true(strpos($tools[1]['description'], 'grp') !== false, 'read_canvas names grp');
	pg_assert_true(isset(ws_api_canvas_returns()['layers'][0]['grp']), 'the read declares grp');

	$layer = ws_canvas_layer_read(array('id' => 'a', 'type' => 'rect', 'grp' => array('g2', 'g1')));
	pg_assert_same(array('g2', 'g1'), $layer['grp'], 'the read gives the groups, the outermost first');
	pg_assert_same(array(), ws_canvas_layer_read(array('id' => 'b', 'type' => 'rect'))['grp'], 'none for a layer outside groups');
}

function test_workspace_canvas_save_pptx_slides()
{
	if (class_exists('ZipArchive')) {
		pg_assert_true(in_array('pptx', ws_canvas_save_formats(), true), 'pptx is a save format where ZipArchive is');
	}

	$values = array_column(array_column(ws_canvas_api_routes(), null, 'id')['workspace.messages.canvas.save']['params'], null, 'name')['format']['values'];
	pg_assert_true(in_array('pptx', $values, true), 'the route takes pptx');
	pg_assert_same('Deck.pptx', ws_canvas_save_name('Deck.png', 'x.png', 'pptx'), 'the name takes .pptx');

	$one = ws_canvas_save_slides(workspace_canvas_groups_doc() + array('picture' => 'pending', 'by' => array('handle' => 'x')));
	pg_assert_same(1, count($one), 'a canvas of one scene is one slide');
	pg_assert_true($one[0]['open'] && !isset($one[0]['doc']['picture']) && !isset($one[0]['doc']['by']), 'its own document, the marks left out');

	$doc = ws_canvas_edit_apply(workspace_canvas_groups_doc(), array(
		array('op' => 'scene', 'action' => 'add', 'name' => 'Second'),
		array('op' => 'background', 'background' => '#112233'),
		array('op' => 'scene', 'action' => 'move', 'position' => 1),
	))['doc'];
	$slides = ws_canvas_save_slides($doc);

	pg_assert_same(2, count($slides), 'a slide per scene');
	pg_assert_same(array('Second', true), array($slides[0]['name'], $slides[0]['open']), 'in playing order, named by the scene');
	pg_assert_same('#112233', $slides[0]['doc']['artboard']['background'], 'the open scene as it is');
	pg_assert_same(false, $slides[1]['open'], 'the other scene');
	pg_assert_same('s1', $slides[1]['doc']['scene'], 'drawn with that scene open');
	pg_assert_same(5, count($slides[1]['doc']['layers']), 'its own layers');
	pg_assert_same('#ffffff', $slides[1]['doc']['artboard']['background'], 'its own background');
	pg_assert_true(strpos($slides[1]['name'], '2') !== false, 'an unnamed scene is called by its number');
}

function test_workspace_canvas_save_pptx_written_by_the_editors_writer()
{
	if (!function_exists('imagepng') || !class_exists('ZipArchive')) {
		return;
	}

	require_once(PG_FUNCTIONS_DIR . '/includes/fn/office_pptx_write.php');
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/office_pptx_design.php');

	$picture = imagecreatetruecolor(160, 90);
	imagesavealpha($picture, true);
	imagefill($picture, 0, 0, imagecolorallocatealpha($picture, 0, 0, 0, 127));
	ob_start();
	imagepng($picture);
	$png = ob_get_clean();

	$stem = sys_get_temp_dir() . '/pg_ws_pptx_' . bin2hex(random_bytes(4));
	pg_assert_true(ws_canvas_save_jpeg($png, $stem . '-1.jpeg'), 'a slide\'s JPEG written');

	$size = getimagesize($stem . '-1.jpeg');
	pg_assert_same(array(160, 90, IMAGETYPE_JPEG), array($size[0], $size[1], $size[2]), 'at the board\'s size');

	$jpeg = imagecreatefromjpeg($stem . '-1.jpeg');
	pg_assert_true((imagecolorat($jpeg, 5, 5) & 0xFFFFFF) > 0xF0F0F0, 'a clear board is white');

	pg_assert_true(pg_pptx_write_slides($stem . '.pptx', 160, 90, array(array('name' => 'One', 'jpeg' => $stem . '-1.jpeg'), array('name' => 'Two', 'jpeg' => $stem . '-1.jpeg')), 'Deck'), 'the presentation written');

	$read = pg_pptx_design_read($stem . '.pptx');
	pg_assert_same(2, count($read['slides'] ?? array()), 'a slide per scene read back');

	@unlink($stem . '-1.jpeg');
	@unlink($stem . '.pptx');
}
