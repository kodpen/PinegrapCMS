<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a picture in a proposal of a "Complete with an assistant" flow
 * box (includes/workspace/assist_picture.php): the ids a job may name, what a
 * field takes, a file that is gone, moved or changed before the apply, a
 * step of a chain and what a reader of the card sees.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_picture.php');
require_once(__DIR__ . '/helpers/source_reader.php');

/**
 * What decides on a picture, copied under the prefix wapt_ with the job, its
 * files and the database played. Defined once.
 */
function workspace_assist_picture_load()
{
	if (function_exists('wapt_ws_assist_picture_args')) {
		return;
	}

	$copied = array('ws_assist_picture_list', 'ws_assist_picture_known', 'ws_assist_picture_within', 'ws_assist_picture_fields', 'ws_assist_picture_args', 'ws_assist_pictures_lay', 'ws_assist_pictures_wait',
		'ws_assist_picture_put', 'ws_assist_picture_made', 'ws_assist_picture_put_before', 'ws_assist_picture_keep', 'ws_assist_picture_worded');
	$answers = array(
		'ws_assist_config_change'  => '$GLOBALS["wapt"]["config"] = call_user_func(func_get_arg(1), $GLOBALS["wapt"]["config"]); return true;',
		'ws_ai_viewer'             => 'return array("id" => 3, "role" => 3);',
		'pg_file_refused'          => 'return in_array(func_get_arg(0), $GLOBALS["wapt"]["closed"], true);',
		'pg_folder_binned'         => 'return func_get_arg(0) === 99;',
		'pg_file_local_copy'       => 'return $GLOBALS["wapt"]["path"];',
		'pg_load_user_row'         => 'return array("id" => 3, "role" => 3);',
		'ws_talk_picture_folder'   => 'return $GLOBALS["wapt"]["target"];',
		'ws_talk_picture_copied'   => '$GLOBALS["wapt"]["copied"]++; return array("id" => 50, "name" => "cover[1].png");',
		'ws_assist_picture_sum'    => 'return $GLOBALS["wapt"]["sums"][func_get_arg(0)] ?? "";',
		'ws_assist_made_discard'   => '$GLOBALS["wapt"]["thrown"][] = func_get_arg(0);',
		'ws_assist_made_rows'      => 'return array(7 => array_map(function ($one) { return array("title" => in_array($one["file_id"], $GLOBALS["wapt"]["closed"], true) ? "A picture" : $one["name"]); }, func_get_arg(1)[7]["made"]));',
		'ws_change_log'            => '',
		'ws_message_touch'         => '',
		'ws_assist_applying'       => 'return $GLOBALS["wapt"]["applying"];',
		'ws_assist_deciding'       => 'return $GLOBALS["wapt"]["deciding"];',
		'ws_assist_log'            => '$GLOBALS["wapt"]["log"][] = array(func_get_arg(1), func_get_arg(2));',
		'db_item'                  => 'return $GLOBALS["wapt"]["file"];',
		'db_value'                 => 'return (strpos(func_get_arg(0), "SELECT config") !== false) ? json_encode($GLOBALS["wapt"]["config"]) : "cover[1].png";',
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

// A job that made m1 (file 10) and m2 (file 11); m3 is still being made.
function workspace_assist_picture_site($with = array())
{
	workspace_assist_picture_load();
	$path = sys_get_temp_dir() . '/pg_wapt_' . getmypid() . '.png';

	if (!is_file($path)) {
		imagepng(imagecreatetruecolor(8, 6), $path);
		register_shutdown_function(function () use ($path) {
			is_file($path) && unlink($path);
		});
	}

	$GLOBALS['wapt'] = $with + array('closed' => array(), 'path' => $path, 'copied' => 0, 'thrown' => array(), 'log' => array(), 'applying' => false, 'deciding' => false,
		'target' => array('ok' => true, 'folder' => 40), 'sums' => array(50 => 'same', 51 => 'same'), 'file' => array('id' => 10, 'name' => 'cover.png', 'folder' => 7),
		'config' => array('made' => array(
			array('id' => 'm1', 'token' => '', 'kind' => 'picture', 'file_id' => 10, 'name' => 'cover.png'),
			array('id' => 'm2', 'token' => '', 'kind' => 'design', 'file_id' => 11, 'name' => 'side.png'),
			array('id' => 'm3', 'token' => 'busy', 'kind' => 'design', 'file_id' => 0),
		)));
}

function workspace_assist_picture_ask($value, $field = 'images', $type = 'product')
{
	return wapt_ws_assist_picture_args(array('id' => 7, 'actor_id' => 3), array('type' => $type, 'action' => 'update', 'id' => 5, 'field' => $field, 'value' => $value));
}

function test_workspace_assist_picture_ids()
{
	foreach (array('m1' => true, 'm12' => true, 'm0' => false, 'm01' => false, 'p1' => false, 'm1.png' => false, "m1\n" => false, '../m1' => false) as $id => $is) {
		pg_assert_same($is, ws_assist_picture_is($id), json_encode($id));
	}

	pg_assert_same(true, ws_change_job_pictures(array('assist_job_id' => 7, 'fields' => '[{"name":"images","to":["m1"]}]')));
	pg_assert_same(false, ws_change_job_pictures(array('assist_job_id' => 0, 'fields' => '[{"name":"images","to":["m1"]}]')), 'no job, no picture of one');
	pg_assert_same(false, ws_change_job_pictures(array('assist_job_id' => 7, 'fields' => '[{"name":"images","to":["m1.png"]}]')));
}

// Another job's id, one still being made, one whose file the person may not
// open and one that never was: the same words.
function test_workspace_assist_picture_foreign_ids()
{
	workspace_assist_picture_site(array('closed' => array(11)));

	foreach (array('m9', 'm3', 'm2', '["m1", "m9"]') as $id) {
		pg_assert_same(array('error' => ws_assist_picture_missing()), workspace_assist_picture_ask($id), $id);
	}
}

function test_workspace_assist_picture_args()
{
	workspace_assist_picture_site();

	pg_assert_same(array('m1', 'old.jpg'), workspace_assist_picture_ask('["m1", "old.jpg", "m1"]')['value'], 'the file names it keeps stay, a double goes');
	pg_assert_same(array('m1', 'm2'), workspace_assist_picture_ask('/files/cover.png?v=2, side.png')['value'], 'a made file by its address or name');
	pg_assert_same(array('m2'), workspace_assist_picture_ask('m2', 'images', 'product_group')['value']);
	pg_assert_contains('takes no picture', workspace_assist_picture_ask('m1', 'title')['error']);
	pg_assert_same('m9 of the range', workspace_assist_picture_ask('m9 of the range', 'title')['value'], 'other words are words');
	pg_assert_contains('at most 30 pictures, and this gives 31', workspace_assist_picture_ask(array_fill(0, 31, 'a.jpg'))['error']);
	pg_assert_contains('cannot be put on a record yet', workspace_assist_picture_ask(array('source' => 'openverse', 'id' => 'x'))['error']);
	pg_assert_contains('cannot be put on a record yet', workspace_assist_picture_ask('["m1", {"source": "openverse", "id": "x"}]')['error']);

	$job = array('id' => 7, 'actor_id' => 3);
	$sent = array('type' => 'product', 'action' => 'update', 'id' => 5, 'fields' => '{"title": "Mug", "images": "m1"}');
	pg_assert_same(array('title' => 'Mug', 'images' => array('m1')), wapt_ws_assist_picture_args($job, $sent)['fields'], 'several fields of one call');
	$plain = array('type' => 'product', 'id' => 5, 'fields' => '{"title": "Mug"}');
	pg_assert_same($plain, wapt_ws_assist_picture_args($job, $plain), 'a call without a picture is left as it came');

	$chain = array('chain' => array(array('type' => 'product', 'id' => 5, 'fields' => array('title' => 'Mug')), array('type' => 'product', 'id' => 6, 'fields' => array('images' => 'cover.png'))));
	pg_assert_same(array('m1'), wapt_ws_assist_picture_args($job, $chain)['chain'][1]['fields']['images'], 'a step of a chain too');
	$chain['chain'][1]['fields']['images'] = 'm9';
	pg_assert_contains('chain[1]: There is no such picture', wapt_ws_assist_picture_args($job, $chain)['error']);
}

// The ids are known round one check only, and to no other change.
function test_workspace_assist_picture_known_within()
{
	workspace_assist_picture_site();
	pg_assert_same(array(), wapt_ws_assist_picture_known());
	pg_assert_same(array('m1', 'm2'), wapt_ws_assist_picture_within(7, function () {
		wapt_ws_assist_picture_within(0, function () {
			pg_assert_same(array(), wapt_ws_assist_picture_known());
		});

		return wapt_ws_assist_picture_known();
	}));

	try {
		wapt_ws_assist_picture_within(7, function () {
			throw new RuntimeException('stopped');
		});
	} catch (RuntimeException $stopped) {
		pg_assert_same('stopped', $stopped->getMessage());
	}

	pg_assert_same(0, ws_assist_picture_job(), 'taken back after an error too');
}

function workspace_assist_picture_lay($images)
{
	return wapt_ws_assist_pictures_lay(array('id' => 3), array('assist_job_id' => 7, 'record_type' => 'product'), array(
		'fields' => array(array('name' => 'images', 'from' => array('old.jpg'), 'to' => $images), array('name' => 'title', 'from' => 'a', 'to' => 'm1')),
		'values' => array('images' => $images, 'title' => 'm1')));
}

// Applied: the id becomes the public file's name; two proposals share it.
function test_workspace_assist_picture_lay()
{
	workspace_assist_picture_site();
	$out = workspace_assist_picture_lay(array('m1', 'old.jpg'));
	pg_assert_same(array('cover[1].png', 'old.jpg'), $out['values']['images']);
	pg_assert_same($out['values']['images'], $out['fields'][0]['to'], 'the change names what was put, for its Undo');
	pg_assert_same('m1', $out['values']['title'], 'a text stays the text it is');
	pg_assert_contains('cover[1].png', $out['said']);
	pg_assert_same(1, $GLOBALS['wapt']['copied']);

	workspace_assist_picture_lay(array('m1'));
	pg_assert_same(1, $GLOBALS['wapt']['copied'], 'a second proposal takes the same file');
	$GLOBALS['wapt']['sums'][50] = 'changed since';
	workspace_assist_picture_lay(array('m1'));
	pg_assert_same(2, $GLOBALS['wapt']['copied'], 'a public copy somebody changed is not used again');
	pg_assert_same(null, workspace_assist_picture_lay(array('old.jpg')));
}

// What cannot be put refuses, names no file and puts nothing.
function test_workspace_assist_picture_lay_refused()
{
	$cases = array(
		'deleted' => array(array('file' => null), 'm1', 'deleted from Files'),
		'binned'  => array(array('file' => array('id' => 10, 'name' => 'cover.png', 'folder' => 99)), 'm1', 'deleted from Files'),
		'moved'   => array(array('closed' => array(10)), 'm1', 'may not open'),
		'broken'  => array(array('path' => __FILE__), 'm1', 'no longer a picture'),
		'unknown' => array(array(), 'm9', 'no longer there'),
		'folder'  => array(array('target' => array('ok' => false, 'error' => 'You may not add files.')), 'm1', 'may not add files'),
	);

	foreach ($cases as $name => $case) {
		workspace_assist_picture_site($case[0]);
		$out = workspace_assist_picture_lay(array($case[1]));
		pg_assert_contains($case[2], $out['error'], $name);
		pg_assert_same(false, strpos($out['error'], 'cover'), $name . ': the card\'s readers learn no file name');
		pg_assert_same(0, $GLOBALS['wapt']['copied'], $name);
	}
}

// Two presses at once: one file stays, the other's is taken away.
function test_workspace_assist_picture_keep_race()
{
	workspace_assist_picture_site();
	$GLOBALS['wapt']['config']['made'][0]['put'] = array('id' => 50, 'folder' => 40, 'sum' => 's', 'bytes' => 'same');

	pg_assert_same('cover[1].png', wapt_ws_assist_picture_keep(7, 'm1', null, 51, 40, 's'));
	pg_assert_same(array(51), $GLOBALS['wapt']['thrown']);
	pg_assert_same(50, $GLOBALS['wapt']['config']['made'][0]['put']['id']);
}

// A picture that waits asks for the approvals again; a chain's step stops
// the chain; nothing is copied for a change that went stale.
function test_workspace_assist_picture_waits()
{
	workspace_assist_picture_site(array('applying' => true, 'deciding' => 'person'));
	$change = array('id' => 4, 'assist_job_id' => 7, 'record_type' => 'product', 'record_id' => 5, 'message_id' => 1);
	wapt_ws_assist_pictures_wait($change, 'Later.');
	list($kind, $values) = $GLOBALS['wapt']['log'][0];
	$approved = function ($by) {
		return array('kind' => 'approved', 'values' => array('change' => 4, 'by' => $by));
	};

	pg_assert_same(array(2), ws_assist_approvals_of(array($approved(1), array('kind' => $kind, 'values' => $values), $approved(2)), 4));
	pg_assert_same(array(1), ws_assist_approvals_of(array($approved(1), array('kind' => $kind, 'values' => array('change' => 5) + $values)), 4), 'another change keeps its own');

	workspace_assist_picture_site(array('applying' => true));
	wapt_ws_assist_pictures_wait($change, 'Later.');
	pg_assert_same(array(), $GLOBALS['wapt']['log'], 'a job applying its own change logs it itself');

	$apply = pg_test_function_source('ws_change_apply');
	$lay = strpos($apply, 'ws_assist_pictures_lay(');
	pg_assert_true($lay > strpos($apply, '$laid = ws_change_apply_record_check('));
	pg_assert_true($lay < strpos($apply, '$done = ws_change_write('));
	pg_assert_true(strpos($apply, "\$release('failed', \$pictures['error'])") < strpos($apply, "SET status = 'pending', error = ?"));
}

// The card's texts by the reader's right on the file.
function test_workspace_assist_picture_worded()
{
	workspace_assist_picture_site(array('closed' => array(11)));
	$row = array('id' => 1, 'assist_job_id' => 7, 'fields' => '[{"name":"images","to":["m1","m2","old.jpg"]}]');
	$fields = json_decode(wapt_ws_assist_picture_worded(array('id' => 9), array($row))[0]['fields'], true);
	pg_assert_same(array('cover.png', 'A picture', 'old.jpg'), $fields[0]['to']);

	$other = array('id' => 2, 'assist_job_id' => 0, 'fields' => $row['fields']);
	pg_assert_same(array($other), wapt_ws_assist_picture_worded(array('id' => 9), array($other)));
}

// Whoever loads the file has what it calls: a channel that lists such a
// change has loaded nothing else of a job's makings.
function test_workspace_assist_picture_loads()
{
	$source = str_replace("\r", '', (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/assist_picture.php'));
	$load = strpos($source, "\nrequire_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_making.php');\n");

	pg_assert_true(($load !== false) && ($load < strpos($source, "\nfunction ")), 'loaded with the file, outside every function');
}

// Told back to the assistant, a job's picture is a word, never its id; the
// same text outside a job's check stays a file's name.
function test_workspace_assist_picture_told_back()
{
	$field = array('images', 0, 'Pictures', '');
	$inside = ws_assist_picture_within(7, function () use ($field) {
		return ws_pr_show($field, array('m1', 'old.jpg'));
	});

	pg_assert_true((strpos($inside, 'm1') === false) && (strpos($inside, lang('A picture') . ', old.jpg') !== false), $inside);
	pg_assert_true(strpos(ws_pr_show($field, array('m1')), 'm1') !== false);
}
