<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a picture in a proposal of a "Complete with an assistant" flow
 * box (includes/workspace/assist_picture.php, assist_picture_card.php): the
 * ids a job may name, what a field takes, what happens to a file that is
 * gone, moved or changed before the apply, the Undo's values and what a
 * reader of the card sees.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_picture_card.php');
require_once(__DIR__ . '/helpers/source_reader.php');

/**
 * What decides on a picture, copied under the prefix wapt_ with the job, its
 * files, the photo source and the database played. Defined once.
 */
function workspace_assist_picture_load()
{
	if (function_exists('wapt_ws_assist_picture_args')) {
		return;
	}

	$copied = array('ws_assist_picture_args', 'ws_assist_picture_choose', 'ws_assist_pictures_lay', 'ws_assist_picture_put', 'ws_assist_picture_made', 'ws_assist_picture_put_before',
		'ws_assist_picture_fetched', 'ws_assist_picture_photo', 'ws_assist_picture_keep', 'ws_assist_picture_target', 'ws_assist_pictures_wait', 'ws_assist_picture_within', 'ws_assist_picture_known');
	$answers = array(
		'ws_assist_picture_config' => 'return $GLOBALS["wapt"]["config"];',
		'ws_assist_config_change'  => '$GLOBALS["wapt"]["config"] = call_user_func(func_get_arg(1), $GLOBALS["wapt"]["config"]); return true;',
		'ws_ai_viewer'             => 'return array("id" => 3, "role" => 3);',
		'pg_file_refused'          => 'return in_array(func_get_arg(0), $GLOBALS["wapt"]["closed"], true);',
		'pg_folder_binned'         => 'return func_get_arg(0) === 99;',
		'pg_file_local_copy'       => 'return $GLOBALS["wapt"]["paths"][func_get_arg(0)] ?? "";',
		'pg_load_user_row'         => 'return array("id" => 3, "role" => 3);',
		'pg_folder_edit_access'    => 'return $GLOBALS["wapt"]["edits"];',
		'pg_files_include_erp_document' => 'return false;',
		'pg_file_versions_ready'   => 'return true;',
		'pg_image_is_animated'     => 'return false;',
		'ws_canvas_ai_photo_load'  => 'return true;',
		'ws_canvas_ai_photo_had'   => 'return (int) (func_get_arg(1)["photos"] ?? 0);',
		'ws_canvas_photo_find'     => '$GLOBALS["wapt"]["asked"]++; return $GLOBALS["wapt"]["photo"];',
		'ws_canvas_photo_layer_credit' => 'return array("source" => "openverse", "creator" => "Maria", "license" => "cc0");',
		'ws_assist_picture_credit' => 'return empty(func_get_arg(0)["credit"]) ? "" : "Photo by Maria";',
		'ws_canvas_ai_photo_as'    => 'return call_user_func(func_get_arg(1));',
		'pg_site_photos_file'      => '$GLOBALS["wapt"]["fetched"]++; return $GLOBALS["wapt"]["keeps"] ? array("id" => 50) : null;',
		'ws_assist_picture_folder' => 'return array("folder" => 40);',
		'ws_talk_picture_copied'   => '$GLOBALS["wapt"]["copied"]++; return array("id" => 50, "name" => "cover[1].png");',
		'ws_assist_picture_sum'    => 'return $GLOBALS["wapt"]["sums"][func_get_arg(0)] ?? "";',
		'ws_assist_made_discard'   => '$GLOBALS["wapt"]["thrown"][] = func_get_arg(0);',
		'ws_change_log'            => '',
		'ws_message_touch'         => '',
		'ws_assist_applying'       => 'return $GLOBALS["wapt"]["applying"];',
		'ws_assist_deciding'       => 'return $GLOBALS["wapt"]["deciding"];',
		'ws_assist_log'            => '$GLOBALS["wapt"]["log"][] = array(func_get_arg(1), func_get_arg(2));',
		'db_q'                     => '$GLOBALS["wapt"]["written"][] = func_get_arg(1); return true;',
		'db_item'                  => 'return $GLOBALS["wapt"]["file"];',
		'db_value'                 => 'return (strpos(func_get_arg(0), "SELECT name FROM files") !== false) ? $GLOBALS["wapt"]["public"] : "";',
	);
	$code = '';

	foreach ($answers as $name => $body) {
		$code .= 'function wapt_' . $name . '() { ' . $body . " }\n";
	}

	foreach ($copied as $name) {
		$code .= pg_test_function_source($name) . "\n";
	}

	$names = array_merge($copied, array_keys($answers));
	eval(preg_replace('/(?<![A-Za-z0-9_\'"$>])(' . implode('|', $names) . ')\(/', 'wapt_$1(', $code));
}

// A picture file on the disk of the test, by its colour.
function workspace_assist_picture_file($name, $colour = array(20, 90, 160))
{
	$path = sys_get_temp_dir() . '/pg_wapt_' . getmypid() . '_' . $name;
	$image = imagecreatetruecolor(8, 6);
	imagefill($image, 0, 0, imagecolorallocate($image, $colour[0], $colour[1], $colour[2]));
	(substr($name, -3) === 'jpg') ? imagejpeg($image, $path) : imagepng($image, $path);
	register_shutdown_function(function () use ($path) {
		if (is_file($path)) {
			unlink($path);
		}
	});

	return $path;
}

// A job that made m1 (file 10) and m2 (file 11) and chose p1.
function workspace_assist_picture_site($with = array())
{
	workspace_assist_picture_load();
	$path = workspace_assist_picture_file('cover.png');
	$GLOBALS['wapt'] = $with + array('closed' => array(), 'edits' => true, 'asked' => 0, 'fetched' => 0, 'copied' => 0, 'keeps' => true, 'thrown' => array(), 'log' => array(), 'written' => array(),
		'applying' => false, 'deciding' => false, 'public' => 'cover[1].png', 'paths' => array(10 => $path, 50 => $path), 'sums' => array(50 => 'same'),
		'file' => array('id' => 10, 'name' => 'cover.png', 'folder' => 7, 'type' => 'png', 'design' => 0),
		'photo' => array('error' => '', 'record' => array('id' => 'abc', 'title' => 'Bakery oven', 'thumb' => 'https://api.openverse.org/t', 'width' => 30, 'height' => 20, 'creditRequired' => false)),
		'config' => array(
			'made'   => array(
				array('id' => 'm1', 'key' => '1', 'sum' => '1', 'token' => '', 'kind' => 'picture', 'file_id' => 10, 'name' => 'cover.png', 'alt' => 'A mug', 'time' => 1),
				array('id' => 'm2', 'key' => '2', 'sum' => '2', 'token' => '', 'kind' => 'design', 'file_id' => 11, 'name' => 'side.png', 'alt' => '', 'time' => 1),
				array('id' => 'm3', 'key' => '3', 'sum' => '3', 'token' => 'busy', 'kind' => 'design', 'file_id' => 0, 'time' => 1),
			),
			'photos' => array(array('id' => 'p1', 'source' => 'openverse', 'photo' => 'known', 'title' => 'Bread', 'alt' => 'Bread', 'credit' => array('source' => 'openverse'), 'thumb' => 'https://api.openverse.org/t')),
		));
}

// The arguments of a proposal after the pictures were looked at.
function workspace_assist_picture_ask($value, $type = 'product', $field = 'images', &$state = array())
{
	return wapt_ws_assist_picture_args(array('id' => 1), $state, array('id' => 7, 'actor_id' => 3), array('type' => $type, 'action' => 'update', 'id' => 5, 'field' => $field, 'value' => $value));
}

function test_workspace_assist_picture_parts()
{
	$photo = array('source' => 'openverse', 'id' => 'x');

	pg_assert_same(array('m1', 'a.jpg'), ws_assist_picture_parts('m1, a.jpg', 'many'));
	pg_assert_same(array('m1', $photo), ws_assist_picture_parts('["m1", {"source": "openverse", "id": "x"}]', 'many'));
	pg_assert_same(array($photo), ws_assist_picture_parts($photo, 'many'), 'one photo without a list');
	pg_assert_same(array('m1'), ws_assist_picture_parts('m1', 'one'));
	pg_assert_same(null, ws_assist_picture_parts(array('m1', 'm2'), 'one'));
	pg_assert_same(array('sd_3' => 'm1'), ws_assist_picture_parts('{"sd_3": "m1"}', 'places'));
	pg_assert_same(null, ws_assist_picture_parts($photo, 'places'), 'a photo is no map of places');
	pg_assert_same(null, ws_assist_picture_parts(array('m1'), 'places'));

	foreach (array('m1' => true, 'p12' => true, 'm0' => false, 'm01' => false, 'x1' => false, 'm1.png' => false, "m1\n" => false, '../m1' => false) as $id => $is) {
		pg_assert_same($is, ws_assist_picture_is($id), json_encode($id));
	}

	pg_assert_same(array('m1', 'p1'), ws_assist_picture_ids(array('m1', 'a.jpg', 'p1', 'm1')));
	pg_assert_same('', ws_assist_picture_shape(array('text', 10, 'Title', 'title')), 'a text takes no picture');
}

// An id of another job, one still being made, one whose file the person may
// not open and one that never was: the same words, and nothing asked outside.
function test_workspace_assist_picture_foreign_ids()
{
	workspace_assist_picture_site(array('closed' => array(11)));
	$words = ws_assist_picture_missing();

	foreach (array('m9', 'm3', 'm2', 'p9') as $id) {
		pg_assert_same(array('error' => $words), workspace_assist_picture_ask($id), $id);
	}

	pg_assert_same(array('error' => $words), workspace_assist_picture_ask('../../data/config.php', 'file', 'picture'), 'a path is no id');
	pg_assert_same(array('error' => $words), workspace_assist_picture_ask(array('source' => 'elsewhere', 'id' => 'x')));
	pg_assert_same(0, $GLOBALS['wapt']['asked']);
}

function test_workspace_assist_picture_args()
{
	workspace_assist_picture_site();

	pg_assert_same(array('m1', 'old.jpg'), workspace_assist_picture_ask('["m1", "old.jpg", "m1"]')['value'], 'the file names it keeps stay, a double goes');
	pg_assert_same(array('m1', 'm2'), workspace_assist_picture_ask(array('/files/cover.png?v=2', 'side.png'))['value'], 'a made file by its address or name');
	pg_assert_same('m1', workspace_assist_picture_ask('m1', 'file', 'picture')['value']);
	pg_assert_same('m1', workspace_assist_picture_ask(array('made' => 'm1'), 'file', 'picture')['value']);
	pg_assert_contains('takes no picture', workspace_assist_picture_ask('m1', 'product', 'title')['error']);
	pg_assert_same('m9 of the range', workspace_assist_picture_ask('m9 of the range', 'product', 'title')['value'], 'other words are words');
	pg_assert_contains('at most 30 pictures, and this gives 31', workspace_assist_picture_ask(array_fill(0, 31, 'a.jpg'))['error']);
	pg_assert_contains('one picture', workspace_assist_picture_ask(array('m1', 'm2'), 'file', 'picture')['error']);
}

// A photo is read once for its credit and never fetched by a proposal.
function test_workspace_assist_picture_photo_chosen()
{
	workspace_assist_picture_site();
	$state = array();
	$photo = array('source' => 'openverse', 'id' => 'abc');

	pg_assert_same(array('p2'), workspace_assist_picture_ask($photo, 'product', 'images', $state)['value']);
	pg_assert_same(array('p2'), workspace_assist_picture_ask($photo, 'product', 'images', $state)['value'], 'the same photo keeps its id');
	pg_assert_same(array(1, 0), array($GLOBALS['wapt']['asked'], $GLOBALS['wapt']['fetched']));
	pg_assert_same('Bakery oven', $GLOBALS['wapt']['config']['photos'][1]['alt']);
	pg_assert_same('Maria', $GLOBALS['wapt']['config']['photos'][1]['credit']['creator']);

	$state = array('photos' => WS_CANVAS_AI_PHOTOS);
	pg_assert_contains('at most', workspace_assist_picture_ask(array('source' => 'openverse', 'id' => 'other'), 'product', 'images', $state)['error']);
	pg_assert_contains('credit', workspace_assist_picture_ask(array('source' => 'unsplash', 'id' => 'other'))['error']);

	$GLOBALS['wapt']['photo']['record']['creditRequired'] = true;
	pg_assert_contains('credit', workspace_assist_picture_ask(array('source' => 'openverse', 'id' => 'other'))['error']);
	$GLOBALS['wapt']['photo'] = array('error' => 'missing', 'record' => null);
	pg_assert_same(ws_assist_picture_missing(), workspace_assist_picture_ask(array('source' => 'openverse', 'id' => 'other'))['error']);
	pg_assert_same(2, count($GLOBALS['wapt']['config']['photos']));
}

// The ids are known round one check only, and to no other change.
function test_workspace_assist_picture_known_within()
{
	workspace_assist_picture_site();
	$field = array('file_picture', 0, 'Picture', 'id');

	pg_assert_same(null, ws_assist_picture_value($field, 'm1'), 'a talk or an application gives none');
	pg_assert_same(array(), wapt_ws_assist_picture_known());
	$inside = wapt_ws_assist_picture_within(7, function () {
		wapt_ws_assist_picture_within(0, function () {
			pg_assert_same(array(), wapt_ws_assist_picture_known());
		});

		return wapt_ws_assist_picture_known();
	});
	pg_assert_same(array('m1', 'm2', 'p1'), $inside);

	try {
		wapt_ws_assist_picture_within(7, function () {
			throw new RuntimeException('stopped');
		});
	} catch (RuntimeException $stopped) {
		pg_assert_same('stopped', $stopped->getMessage());
	}

	pg_assert_same(0, ws_assist_picture_job(), 'taken back after an error too');

	$types = ws_change_types();
	pg_assert_same(false, isset($types['file']['fields']['picture']), 'no other change is offered the field');
	pg_assert_same('file_picture', ws_change_field($types['file'], 'picture')[0]);
	pg_assert_same(false, array_key_exists('picture', ws_change_fields_for($types['file'], 'update')));
}

// Applied: ids become names, the credit stands beside them, one file serves
// two proposals.
function test_workspace_assist_picture_lay()
{
	workspace_assist_picture_site();
	$change = array('id' => 1, 'assist_job_id' => 7, 'record_type' => 'product', 'record_id' => 5);
	$value = array('m1', 'old.jpg', 'p1');
	$laid = array('fields' => array(array('name' => 'images', 'from' => array('old.jpg'), 'to' => $value), array('name' => 'title', 'from' => 'a', 'to' => 'b')), 'values' => array('images' => $value, 'title' => 'b'));
	$GLOBALS['wapt']['sums'][50] = 'same';
	$out = wapt_ws_assist_pictures_lay(array('id' => 3), $change, $laid);

	pg_assert_same(array('cover[1].png', 'old.jpg'), $out['values']['images'], 'the stand-in gives both pictures one name, kept once');
	pg_assert_same('b', $out['values']['title']);
	pg_assert_same($out['values']['images'], $out['fields'][0]['to'], 'the change names what was put, for its Undo');
	pg_assert_same(array('m1', 'p1'), array_column($out['fields'][0]['put'], 'id'));
	pg_assert_contains('Photo by Maria', $out['said']);
	pg_assert_same(array(1, 1), array($GLOBALS['wapt']['copied'], $GLOBALS['wapt']['fetched']));
	pg_assert_contains('Photo by Maria', $GLOBALS['wapt']['written'][0][0], 'the photo\'s file carries its credit');

	wapt_ws_assist_pictures_lay(array('id' => 3), $change, $laid);
	pg_assert_same(array(1, 1), array($GLOBALS['wapt']['copied'], $GLOBALS['wapt']['fetched']), 'a second proposal takes the same files');

	$GLOBALS['wapt']['sums'][50] = 'changed since';
	wapt_ws_assist_pictures_lay(array('id' => 3), $change, $laid);
	pg_assert_same(array(2, 2), array($GLOBALS['wapt']['copied'], $GLOBALS['wapt']['fetched']), 'a public copy somebody changed is not used again');

	pg_assert_same(null, wapt_ws_assist_pictures_lay(array('id' => 3), $change, array('fields' => array(), 'values' => array('images' => array('old.jpg'), 'title' => 'm1'))), 'no picture, nothing to do');
}

// What cannot be put refuses, names no file and puts nothing.
function test_workspace_assist_picture_lay_refused()
{
	$change = array('id' => 1, 'assist_job_id' => 7, 'record_type' => 'product', 'record_id' => 5);
	$lay = function ($id) use ($change) {
		return wapt_ws_assist_pictures_lay(array('id' => 3), $change, array('fields' => array(array('name' => 'images', 'to' => array($id))), 'values' => array('images' => array($id))));
	};
	$gone = array('id' => 10, 'name' => 'cover.png', 'folder' => 99, 'type' => 'png', 'design' => 0);
	$cases = array(
		'deleted' => array(array('file' => null), 'm1', 'deleted from Files'),
		'binned'  => array(array('file' => $gone), 'm1', 'deleted from Files'),
		'moved'   => array(array('closed' => array(10)), 'm1', 'may not open'),
		'broken'  => array(array('paths' => array(10 => __FILE__)), 'm1', 'no longer a picture'),
		'missing' => array(array('photo' => array('error' => 'missing', 'record' => null)), 'p1', 'no longer offered'),
		'down'    => array(array('photo' => array('error' => 'down', 'record' => null)), 'p1', 'did not answer'),
		'unkept'  => array(array('keeps' => false), 'p1', 'could not be kept'),
		'unknown' => array(array(), 'm9', 'no longer there'),
	);

	foreach ($cases as $name => $case) {
		workspace_assist_picture_site($case[0]);
		$out = $lay($case[1]);
		pg_assert_contains($case[2], $out['error'], $name);
		pg_assert_same(false, strpos($out['error'], 'cover'), $name . ': the card\'s readers learn no file name');
		pg_assert_same(0, $GLOBALS['wapt']['copied'], $name);
	}

	workspace_assist_picture_site();
	pg_assert_contains('did not answer', wapt_ws_assist_picture_put(7, 'p1', array('id' => 3), 'many', 1)['error'], 'no further photo past the press\'s time');
	pg_assert_same(0, $GLOBALS['wapt']['asked']);
}

// Two presses at once: one file stays, the other's is taken away.
function test_workspace_assist_picture_keep_race()
{
	workspace_assist_picture_site();
	$GLOBALS['wapt']['sums'] = array(50 => 'same', 51 => 'same');
	$GLOBALS['wapt']['config']['photos'][0]['put'] = array('id' => 50, 'folder' => 40, 'sum' => '', 'bytes' => 'same');

	pg_assert_same('cover[1].png', wapt_ws_assist_picture_keep(7, 'p1', null, 51, 40, '')['name']);
	pg_assert_same(array(51), $GLOBALS['wapt']['thrown']);
	pg_assert_same(50, $GLOBALS['wapt']['config']['photos'][0]['put']['id']);
}

// A picture that waits asks for the approvals again.
function test_workspace_assist_picture_waits()
{
	workspace_assist_picture_site(array('applying' => true, 'deciding' => 'person'));
	$change = array('id' => 4, 'assist_job_id' => 7, 'record_type' => 'product', 'record_id' => 5, 'message_id' => 1);
	wapt_ws_assist_pictures_wait($change, 'Later.');
	list($kind, $values) = $GLOBALS['wapt']['log'][0];
	$approved = function ($by) {
		return array('kind' => 'approved', 'values' => array('change' => 4, 'by' => $by));
	};

	pg_assert_same(array(1), ws_assist_approvals_of(array($approved(1)), 4));
	pg_assert_same(array(2), ws_assist_approvals_of(array($approved(1), array('kind' => $kind, 'values' => $values), $approved(2)), 4));
	pg_assert_same(array(1), ws_assist_approvals_of(array($approved(1), array('kind' => $kind, 'values' => array('change' => 5) + $values)), 4), 'another change keeps its own');

	workspace_assist_picture_site(array('applying' => true));
	wapt_ws_assist_pictures_wait($change, 'Later.');
	pg_assert_same(array(), $GLOBALS['wapt']['log'], 'a job applying its own change logs it itself');

	$apply = pg_test_function_source('ws_change_apply');
	pg_assert_true(strpos($apply, 'ws_assist_pictures_lay(') > strpos($apply, '$laid = ws_change_apply_record_check('), 'nothing is fetched for a change that went stale');
	pg_assert_true(strpos($apply, 'ws_assist_pictures_lay(') < strpos($apply, '$done = ws_change_write('));
	pg_assert_contains("SET status = 'pending', error = ?", $apply);
}

// Only a still JPG, PNG or WebP its person may edit takes another picture.
function test_workspace_assist_picture_target()
{
	$ask = function ($file, $with = array()) {
		workspace_assist_picture_site(array('file' => $file) + $with);

		return wapt_ws_assist_picture_target(array('id' => 3, 'role' => 3), 10);
	};
	$file = array('id' => 10, 'name' => 'a.png', 'folder' => 7, 'type' => 'png', 'design' => 0);

	pg_assert_same(false, isset($ask($file)['error']));
	pg_assert_true(isset($ask($file, array('edits' => false))['error']));
	pg_assert_true(isset($ask($file, array('closed' => array(10)))['error']));
	pg_assert_true(isset($ask(array('design' => 1) + $file)['error']), 'a design file is a designer\'s');
	pg_assert_true(isset($ask(array('folder' => 99) + $file)['error']));
	pg_assert_contains('still JPG', $ask(array('name' => 'a.gif') + $file)['error']);
	pg_assert_contains('still JPG', $ask(array('name' => 'a.css') + $file, array('paths' => array(10 => __FILE__)))['error']);
}

// The Undo puts back by the bytes; both fields are within the reversible tier.
function test_workspace_assist_picture_undo()
{
	pg_assert_same(WS_TIER_REVERSIBLE, ws_change_tier('file', 'update', array('picture')));
	pg_assert_same(WS_TIER_IRREVERSIBLE, ws_change_tier('file', 'update', array('unknown')));
	$row = array('record_type' => 'file', 'action' => 'update', 'record_id' => 5, 'fields' => json_encode(array(array('name' => 'picture', 'from' => 'old', 'to' => 'new', 'put' => array(array('id' => 'm1'))))));
	pg_assert_same(array('action' => 'update', 'fields' => array(array('name' => 'picture', 'from' => 'new', 'to' => 'old'))), ws_agent_undo_reverse($row));
	pg_assert_same('label', ws_change_decision_says('file', 'picture', 'update', true));
}

function test_workspace_assist_picture_as()
{
	$png = (string) file_get_contents(workspace_assist_picture_file('as.png'));
	$clear = imagecreatetruecolor(4, 4);
	imagealphablending($clear, false);
	imagesavealpha($clear, true);
	imagefill($clear, 0, 0, imagecolorallocatealpha($clear, 0, 0, 0, 127));
	ob_start();
	imagepng($clear);
	$clear = (string) ob_get_clean();

	pg_assert_same($png, ws_assist_picture_as($png, 'png'), 'the same format is not drawn again');
	$jpg = ws_assist_picture_as($clear, 'jpg');
	pg_assert_same(IMAGETYPE_JPEG, getimagesizefromstring($jpg)[2]);
	$image = imagecreatefromstring($jpg);
	pg_assert_true((imagecolorat($image, 1, 1) & 0xFF) > 250, 'see-through becomes white');
	pg_assert_same('', ws_assist_picture_as('no picture', 'png'));
}

// A new page: the picture stands in its place with its words and size.
function test_workspace_assist_picture_places()
{
	ws_assist_pn_load();
	$image = function ($id, $props) {
		return array('_id' => $id, 'type' => 'content', 'props' => $props + array('contentType' => 'image'), 'children' => array());
	};
	$tree = array('_id' => 'r', 'type' => 'root', 'props' => array(), 'children' => array(
		$image('a', array('src' => '/old.jpg', 'alt' => 'Old', 'width' => '350', 'height' => '')),
		$image('b', array('src' => '/b.jpg', 'alt' => 'B', '_bindings' => array('src' => 'image'))),
		array('_id' => 'c', 'type' => 'content', 'props' => array('contentType' => 'text', 'text' => 'Words'), 'children' => array()),
	));

	pg_assert_same(array('a' => 'Old'), ws_assist_picture_places($tree), 'a bound picture and a text are no place');
	$new = array('url' => '/new.png', 'alt' => 'New', 'width' => 800, 'height' => 600);
	$props = ws_assist_picture_placed($tree, array('a' => $new))['children'][0]['props'];
	pg_assert_same(array('/new.png', 'New', '800', ''), array($props['src'], $props['alt'], $props['width'], $props['height']));
	pg_assert_same('Said', ws_assist_picture_placed($tree, array('a' => $new), array('a:alt' => 'Said'))['children'][0]['props']['alt']);
	pg_assert_same(null, ws_assist_picture_placed($tree, array('b' => $new)));
	pg_assert_same(null, ws_assist_picture_placed($tree, array('a' => 'm1')), 'an id never becomes an address');
}

// The card: old beside new, by the reader's right, everything escaped.
function test_workspace_assist_picture_card()
{
	$list = array('m1' => array('id' => 'm1', 'file_id' => 10, 'alt' => 'A <b>mug</b>'));
	$change = array('record_id' => 5, 'action' => 'update', 'status' => 'pending');
	$plan = ws_assist_picture_plan($change, array('name' => 'images', 'from' => array('old.jpg'), 'to' => array('m1')), 'many', $list);
	$file = array('id' => 10, 'name' => 'secret-cover.png', 'timestamp' => 5);
	$old = ws_assist_picture_shown($plan['from'][0], array('id' => 4, 'name' => 'old.jpg', 'timestamp' => 5), '');
	$open = ws_assist_picture_shown($plan['to'][0], $file, '');
	$html = ws_assist_picture_row_html(array('images' => array('from' => array($old), 'to' => array($open))));

	pg_assert_contains('secret-cover.png', $html);
	pg_assert_true(strpos($html, 'old.jpg') < strpos($html, 'secret-cover.png'), 'the old one first');
	pg_assert_contains('A &lt;b&gt;mug', $html);
	pg_assert_same(false, strpos($html, '<b>'));

	$closed = ws_assist_picture_shown($plan['to'][0], $file, 'folder');
	$html = ws_assist_picture_row_html(array('images' => array('from' => array(), 'to' => array($closed)))) . ws_assist_picture_list_html(array($closed));
	pg_assert_same(false, strpos($html, 'secret-cover'), 'no name and no address for who may not open it');
	pg_assert_same(false, strpos($html, 'mug'));
	pg_assert_contains('You may not open its folder.', $html);

	$photo = array('id' => 'p1', 'file_id' => 0, 'file' => '', 'alt' => 'Bread', 'credit' => 'Photo by Maria', 'thumb' => 'https://api.openverse.org/v1/images/x/thumb/', 'title' => 'Bread', 'new' => true);
	pg_assert_contains('Photo by Maria', ws_assist_picture_row_html(array(array('from' => array(), 'to' => array(ws_assist_picture_shown($photo, null, 'missing'))))));
	pg_assert_same('', ws_assist_picture_shown(array('thumb' => 'https://evil.example/x.jpg') + $photo, null, 'missing')['thumb'], 'only a photo source\'s own host');
	pg_assert_same('', ws_assist_picture_row_html(array(array('from' => array($old), 'to' => array()))));
	pg_assert_true(ws_assist_picture_in('[{"name":"images","to":["m1"]}]'));
	pg_assert_same(false, ws_assist_picture_in('[{"name":"images","to":["m1.png"]}]'));
}
