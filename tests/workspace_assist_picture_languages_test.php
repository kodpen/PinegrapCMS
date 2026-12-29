<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The words of a job's picture in the site's other languages
 * (includes/workspace/assist_picture_languages.php): how a tool takes them,
 * what is kept, missing or refused, and the places that hand them on.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_picture_languages.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_cover.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_second.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_after_web.php');
require_once(__DIR__ . '/helpers/source_reader.php');

pg_tr_load();

function workspace_assist_pl_tools($languages)
{
	$tool = function ($name) {
		return array('type' => 'function', 'function' => array('name' => $name, 'description' => 'It.', 'parameters' => array('type' => 'object', 'properties' => (object) array('made' => array('type' => 'string')), 'required' => array())));
	};

	return array_column(array_column(ws_assist_pl_tools(array_map($tool, array('find_photos', 'draw_picture', 'draw_canvas', 'edit_canvas', 'write_document')), $languages), 'function'), null, 'name');
}

function test_workspace_assist_picture_languages_tools()
{
	$tools = workspace_assist_pl_tools(array('drawn' => array('de' => 'Deutsch', 'fr' => 'Français'), 'undrawn' => array()));

	foreach (array('draw_picture', 'draw_canvas', 'edit_canvas') as $name) {
		$about = $tools[$name]['parameters']['properties']->words_in['description'] ?? '';
		pg_assert_contains('Deutsch (de), Français (fr)', $about, $name);
	}

	pg_assert_false(isset($tools['find_photos']['parameters']['properties']->words_in) || isset($tools['write_document']['parameters']['properties']->words_in), 'a tool that draws no words');
	$alone = workspace_assist_pl_tools(array('drawn' => array(), 'undrawn' => array()));
	pg_assert_false(isset($alone['draw_picture']['parameters']['properties']->words_in), 'a site of one language');
	pg_assert_same('It.', $alone['draw_picture']['description']);

	// No picture is drawn from right to left: the cover goes without words.
	$right = workspace_assist_pl_tools(array('drawn' => array('de' => 'Deutsch'), 'undrawn' => array('ar' => 'العربية')));
	pg_assert_contains('put no words in a picture', $right['draw_picture']['description']);
	pg_assert_contains('العربية', $right['draw_canvas']['description']);
	pg_assert_false(isset($right['draw_picture']['parameters']['properties']->words_in));
}

function test_workspace_assist_picture_languages_read()
{
	$read = function ($value, $before = array()) {
		return ws_assist_pl_read($value, array('Winter sale', '20% off'), array('de' => 'Deutsch', 'fr' => 'Français'), $before, function () {
			return array();
		});
	};

	$got = $read('{"de": {"Winter  sale": "<b>Winterschlussverkauf</b>", "20% off": "20 % Rabatt", "Not there": "Nicht da"}, "es": {"Winter sale": "Rebajas"}}');
	pg_assert_same(array('de' => array('Winter sale' => 'Winterschlussverkauf', '20% off' => '20 % Rabatt')), $got['words'], 'plain words of the picture\'s own texts, in the site\'s languages');
	pg_assert_same(array('Français' => array('Winter sale', '20% off')), $got['missing'], 'what was not given is named');

	$got = $read(array('de' => array('Winter sale' => '', '20% off' => str_repeat('a', WS_ASSIST_PL_TEXT_MAX + 1))));
	pg_assert_same(array(), $got['words']);
	pg_assert_same(array('Deutsch' => array('Winter sale', '20% off')), $got['refused'], 'an empty and a too long one');

	$got = $read(array('fr' => array('Winter sale' => 'Soldes d’hiver')), array('de' => array('Winter sale' => 'Winterschlussverkauf', 'Gone' => 'Weg')));
	pg_assert_same(array('de' => array('Winter sale' => 'Winterschlussverkauf'), 'fr' => array('Winter sale' => 'Soldes d’hiver')), $got['words'], 'what was given earlier stays, but for a text no longer there');

	foreach (array(null, 'no json', '[]', 7) as $value) {
		pg_assert_same(array(), $read($value)['words']);
	}
}

// In a process of its own: a channel's cards load nothing but the card's file.
function test_workspace_assist_picture_languages_line()
{
	$code = 'define("PG_FUNCTIONS_DIR", ' . var_export(PG_FUNCTIONS_DIR, true) . '); function lang($a) { return $a; } '
		. 'require PG_FUNCTIONS_DIR . "/includes/workspace/assist_picture_card.php"; '
		. '$list = array("m1" => array("file_id" => 5, "words_in" => array("de" => array("a" => "Schluss", "b" => "Rabatt"), "fr" => array("a" => "Soldes"))), "m2" => array("file_id" => 6)); '
		. 'foreach (array("m1", "m2") as $id) { echo ws_assist_picture_plan_own($id, $list, array())["languages"] ?? "none", "|"; }';
	pg_assert_same('DE: Schluss / Rabatt · FR: Soldes|none|', trim((string) shell_exec(escapeshellarg(PHP_BINARY) . ' -d display_errors=1 -r ' . escapeshellarg($code) . ' 2>&1')));
}

function test_workspace_assist_picture_languages_ids()
{
	pg_assert_same(array('m1', 'm2'), ws_assist_pl_ids(array(array('name' => 'files', 'to' => array('cover' => 'm1', 'more' => array(array('id' => 'm2'), array('id' => 'm1')))), array('name' => 'title', 'to' => 'm3 is a road'), array('to' => 'p1'))));
	pg_assert_same(array(), ws_assist_pl_ids(null));
}

// The database paths, read from the source.
function test_workspace_assist_picture_languages_places()
{
	$put = pg_test_function_source('ws_assist_pl_put');
	pg_assert_contains('t.string_id IS NULL', $put, 'a text with a translation keeps it');
	pg_assert_contains("'machine'", $put);

	$lay = pg_test_function_source('ws_assist_picture_put');
	pg_assert_true(strpos($lay, 'ws_talk_picture_copied(') < strpos($lay, 'ws_assist_pl_put('), 'written once the copy has its texts');
	pg_assert_contains('ws_keeper_pictures_all(', pg_test_function_source('ws_keeper_second_start'), 'the second check reads them');
	pg_assert_contains('ws_assist_pl_record(', pg_test_function_source('ws_keeper_second_start'), 'and those of an article\'s publication');
	$list = pg_test_function_source('ws_keeper_after_web_lists');
	pg_assert_true(strpos($list, 'ws_keeper_pictures_shown(') < strpos($list, 'ws_keeper_after_web_links('), 'their links are asked about as the article\'s');
	pg_assert_contains('ws_assist_pl_unseen(', pg_test_function_source('ws_assist_pl_edit'), 'a changed picture is checked again');
	$apply = pg_test_function_source('ws_change_apply');
	pg_assert_same(3, substr_count($apply, '$unlaid();'), 'a change refused once its pictures are put leaves none of them');
	pg_assert_contains('ws_assist_pl_left($viewer, $change)', pg_test_function_source('ws_agent_change_undo'), 'nor does one undone');
	pg_assert_contains('array(\'drew\' => ws_assist_pl_drew_sums($made[\'beside\']))', pg_test_function_source('ws_assist_making_run'), 'a drawing\'s file is noted as the job\'s own');
	pg_assert_contains('ws_assist_pl_drew_note((int) $job[\'id\'], (string) $target[\'one\'][\'id\'], $laid[\'beside\'] ?? array())', pg_test_function_source('ws_assist_making_edit'));
	pg_assert_contains('ws_assist_pl_drew_note($job_id, $id, $source[\'drew\'] ?? array())', $lay, 'and so is its full size');

	foreach (array('ws_change_cover_copy', 'ws_talk_picture_copy') as $name) {
		$source = pg_test_function_source($name);
		pg_assert_false(strpos((string) $source, 'ws_assist_pl_') !== false, $name . ': a person\'s own cover is put as before');
	}
}

// The copying under a public picture, with the database and the files stood in
// for: 10 to 19 the job's pictures, 20 a 3D drawing of its own, 30 a photo in
// a closed folder, 40 a public one, 50 a picture taken from a source.
function workspace_assist_pl_ground_world()
{
	$GLOBALS['plg'] = array(
		'files' => array('m1.png' => 10, 'm2.png' => 11, 'm3.png' => 12, 'm4.png' => 13, 'drawing.webp' => 20, 'closed.jpg' => 30, 'public.jpg' => 40, 'source.jpg' => 50),
		'docs' => array(), 'agent' => array(), 'pending' => array(), 'copied' => array(), 'config' => array(), 'site' => array(), 'changes' => array(),
		'sums' => array(20 => 'drawn'),
	);

	if (function_exists('plg_ws_assist_pl_ground')) {
		return;
	}

	$answers = array(
		'ws_assist_pl_languages'         => 'return array("drawn" => array("de" => "Deutsch"), "undrawn" => array());',
		'pg_picture_tr_hosts'            => 'return array();',
		'pg_picture_tr_url_name'         => 'return (strncmp(func_get_arg(0), PATH, strlen(PATH)) === 0) ? substr(func_get_arg(0), strlen(PATH)) : "";',
		'db_value'                       => 'return preg_match("/WHERE name = \'([^\']*)\'/", func_get_arg(0), $m) ? ($GLOBALS["plg"]["files"][$m[1]] ?? "") : "";',
		'pg_tr_keep_terms'               => 'return array();',
		'db_items'                       => 'return $GLOBALS["plg"]["changes"];',
		'pg_file_open_to_everyone'       => 'return func_get_arg(0) === 40;',
		'ws_assist_made_closed'          => 'return false;',
		'pg_file_local_copy'             => 'return __FILE__;',
		'is_file'                        => 'return true;',
		'file_get_contents'              => 'return "bytes";',
		'pg_image_editor_canvas_file_add' => '$GLOBALS["plg"]["copied"][] = func_get_arg(1); $id = 100 + count($GLOBALS["plg"]["copied"]); return array("ok" => true, "id" => $id, "name" => "copy-" . func_get_arg(1));',
		'ws_assist_picture_sum'          => 'return $GLOBALS["plg"]["sums"][func_get_arg(0)] ?? "";',
		'ws_canvas_open_doc'             => 'return $GLOBALS["plg"]["docs"][func_get_arg(0)] ?? null;',
		'pg_file_versions_newest'        => 'return array("version_no" => 3, "source" => $GLOBALS["plg"]["agent"][func_get_arg(0)] ?? "agent");',
		'ws_assist_picture_list'         => 'return $GLOBALS["plg"]["config"];',
		'ws_assist_pictures_take_back'   => '$GLOBALS["plg"]["back"] = array(func_get_arg(1), func_get_arg(2)); return array("gone.png");',
		'ws_assist_making_target'        => 'return $GLOBALS["plg"]["target"];',
		'ws_assist_picture_put_before'   => 'return in_array((int) func_get_arg(0)["id"], $GLOBALS["plg"]["site"], true) ? "cover.png" : "";',
		'ws_assist_config_change'        => '$GLOBALS["plg"]["kept"] = call_user_func(func_get_arg(1), array("made" => array(array("id" => "m1")), "second_seen" => array(7 => 1)));',
	);
	$copied = array('ws_assist_pl_ground', 'ws_assist_pl_own', 'ws_assist_pl_io', 'ws_assist_pl_left', 'ws_assist_pl_edit', 'ws_assist_pl_of', 'ws_assist_pl_stands', 'ws_assist_pl_waiting', 'ws_assist_pl_unseen');
	$code = '';

	foreach ($answers as $name => $body) {
		$code .= 'function plg_' . $name . '() { ' . $body . " }\n";
	}

	foreach ($copied as $name) {
		$code .= str_replace(array("'ws_assist_pl_io'", "'pg_tr_keep_terms'"), array("'plg_ws_assist_pl_io'", "'plg_pg_tr_keep_terms'"), pg_test_function_source($name)) . "\n";
	}

	eval(preg_replace('/(?<![A-Za-z0-9_\'"$>])(' . implode('|', array_merge($copied, array_keys($answers))) . ')\(/', 'plg_$1(', $code));
}

// A cover's document: a text, and pictures as name => what else its layer says.
function workspace_assist_pl_cover($pictures, $scenes = array())
{
	$layers = array(array('id' => 't1', 'type' => 'text', 'text' => 'Winter sale', 'x' => 10, 'y' => 10, 'w' => 200, 'h' => 40));

	foreach ($pictures as $name => $more) {
		$layers[] = $more + array('id' => 'l' . count($layers), 'type' => 'image', 'src' => PATH . $name, 'fileId' => 1, 'x' => 0, 'y' => 0, 'w' => 800, 'h' => 600);
	}

	return json_decode(json_encode(array('v' => 1, 'artboard' => array('width' => 800, 'height' => 600), 'layers' => $layers) + ($scenes ? array('scenes' => $scenes) : array())));
}

function workspace_assist_pl_made()
{
	return array(
		array('id' => 'm1', 'kind' => 'design', 'file_id' => 10, 'drew' => array('20' => 'drawn')),
		array('id' => 'm2', 'kind' => 'picture', 'file_id' => 11),
		array('id' => 'm3', 'kind' => 'picture', 'file_id' => 12),
		array('id' => 'm4', 'kind' => 'picture', 'file_id' => 13),
		array('id' => 'm5', 'kind' => 'picture', 'file_id' => 50, 'from' => 'https://news.example/one'),
	);
}

function workspace_assist_pl_grounded($pictures, $scenes = array())
{
	$GLOBALS['plg']['copied'] = array();
	$doc = workspace_assist_pl_cover($pictures, $scenes);
	$before = json_encode($doc);
	$ids = plg_ws_assist_pl_ground($doc, 5, array('id' => 3), workspace_assist_pl_made());

	return array($GLOBALS['plg']['copied'], count($ids), json_encode($doc) === $before);
}

// What makes no copy leaves the document as it was: its other languages find
// a picture they may not read, and the page shows the cover as it was drawn.
function test_workspace_assist_picture_languages_ground()
{
	workspace_assist_pl_ground_world();
	$GLOBALS['plg']['docs'] = array(
		11 => workspace_assist_pl_cover(array()),
		12 => workspace_assist_pl_cover(array('closed.jpg' => array())),
		13 => workspace_assist_pl_cover(array('m3.png' => array())),
	);
	$none = array(array(), 0, true);

	pg_assert_same(array(array('drawing.webp'), 1, false), workspace_assist_pl_grounded(array('drawing.webp' => array())), 'the job\'s own 3D drawing');
	pg_assert_same(array(array('m2.png'), 1, false), workspace_assist_pl_grounded(array('m2.png' => array())), 'a picture it drew');
	pg_assert_same(array(array('m2.png'), 1, false), workspace_assist_pl_grounded(array('public.jpg' => array(), 'm2.png' => array())), 'beside one that is public already');

	// A photo from a closed folder, however it is laid in.
	foreach (array('whole' => array(), 'cropped' => array('crop' => array('x' => 0.4, 'y' => 0.4, 'w' => 0.1, 'h' => 0.1)), 'hidden' => array('hidden' => true), 'off the board' => array('x' => 2000), 'clear' => array('opacity' => 0)) as $how => $more) {
		pg_assert_same($none, workspace_assist_pl_grounded(array('closed.jpg' => $more)), 'a closed photo, ' . $how);
		pg_assert_same($none, workspace_assist_pl_grounded(array('drawing.webp' => array(), 'closed.jpg' => $more)), 'nor the job\'s own beside it, ' . $how);
	}

	pg_assert_same($none, workspace_assist_pl_grounded(array('closed.jpg' => array(), 'm2.png' => array())), 'covered by another');
	pg_assert_same($none, workspace_assist_pl_grounded(array('m2.png' => array()), array(array('layers' => array(array('id' => 's', 'src' => PATH . 'closed.jpg'))))), 'in another scene');
	pg_assert_same($none, workspace_assist_pl_grounded(array('source.jpg' => array())), 'a picture taken from a source');
	pg_assert_same($none, workspace_assist_pl_grounded(array('m2.png' => array(), 'gone.png' => array())), 'a file that is no longer there');

	// What was drawn from a closed photo is as closed as the photo.
	pg_assert_same($none, workspace_assist_pl_grounded(array('m3.png' => array())));
	pg_assert_same($none, workspace_assist_pl_grounded(array('m4.png' => array())), 'through a second picture too');
	pg_assert_same($none, workspace_assist_pl_grounded(array('m1.png' => array())), 'one whose document cannot be read');

	$GLOBALS['plg']['agent'][11] = 'canvas';
	pg_assert_same($none, workspace_assist_pl_grounded(array('m2.png' => array())), 'one a person changed since');
	$GLOBALS['plg']['agent'] = array();
	$GLOBALS['plg']['docs'][11]->picture = 'pending';
	pg_assert_same($none, workspace_assist_pl_grounded(array('m2.png' => array())), 'one whose file still shows an earlier drawing');
	$GLOBALS['plg']['docs'][11] = workspace_assist_pl_cover(array('m2.png' => array()));
	pg_assert_same($none, workspace_assist_pl_grounded(array('m2.png' => array())), 'one that names itself');
	$GLOBALS['plg']['sums'][20] = 'another';
	pg_assert_same($none, workspace_assist_pl_grounded(array('drawing.webp' => array())), 'a drawing whose file holds something else now');

	// Its own, but not seen on the cover.
	$GLOBALS['plg']['sums'][20] = 'drawn';
	$GLOBALS['plg']['docs'][11] = workspace_assist_pl_cover(array());
	pg_assert_same(array(array('m2.png'), 1, false), workspace_assist_pl_grounded(array('m2.png' => array(), 'drawing.webp' => array('hidden' => true))));
	pg_assert_same($none, workspace_assist_pl_grounded(array('drawing.webp' => array('x' => -900))));
}

function test_workspace_assist_picture_languages_left()
{
	workspace_assist_pl_ground_world();
	$GLOBALS['plg']['config'] = array(
		'm1' => array('id' => 'm1', 'put' => array('id' => 60, 'bytes' => 'a', 'beside' => array('61' => 'b'))),
		'm2' => array('id' => 'm2', 'put' => array('id' => 62, 'bytes' => 'c')),
		'm3' => array('id' => 'm3', 'put' => array('id' => 63, 'bytes' => 'd', 'beside' => array('64' => 'e'))),
	);
	$change = array('assist_job_id' => 4, 'fields' => json_encode(array(array('name' => 'cover', 'to' => 'm1'), array('name' => 'more', 'to' => 'm2'))));
	pg_assert_same(array('gone.png'), plg_ws_assist_pl_left(array('id' => 3), $change));
	pg_assert_same(array(array(60 => 'a'), array(60 => array('61' => 'b'))), $GLOBALS['plg']['back'], 'the change\'s own cover with its copy; one without copies waits for the next press');

	// Once laid, the field holds the file and names the picture beside it.
	$GLOBALS['plg']['back'] = null;
	plg_ws_assist_pl_left(array('id' => 3), array('assist_job_id' => 4, 'fields' => json_encode(array(array('name' => 'cover', 'to' => 'cover.png', 'put' => array(array('id' => 'm3', 'name' => 'cover.png')))))));
	pg_assert_same(array(63 => 'd'), $GLOBALS['plg']['back'][0]);
	pg_assert_same(array(), plg_ws_assist_pl_left(array('id' => 3), array('assist_job_id' => 0) + $change), 'a person\'s change');
}

// Words given after the cover was put do not reach it, and the answer says so.
function test_workspace_assist_picture_languages_late()
{
	workspace_assist_pl_ground_world();
	$GLOBALS['plg']['target'] = array('one' => array('id' => 'm1', 'put' => array('id' => 60, 'folder' => 5, 'sum' => 'x')), 'version' => 3, 'doc' => json_decode(json_encode(workspace_assist_pl_cover(array())), true));
	$edit = function ($operations, $words = '{"de": {"Winter sale": "Winterschlussverkauf"}}') {
		return plg_ws_assist_pl_edit(array('id' => 4), array(), array('id' => 3), array('made' => 'm1', 'version' => 3, 'operations' => $operations) + (($words === null) ? array() : array('words_in' => $words)), function () {
			return array('ok' => true, 'made' => 'm1', 'version' => 4);
		});
	};

	$before = $edit('[]');
	pg_assert_true($before['ok'] && !isset($before['words_late']), 'not put yet');
	pg_assert_same(array('de' => array('Winter sale' => 'Winterschlussverkauf')), $GLOBALS['plg']['kept']['made'][0]['words_in']);

	$GLOBALS['plg']['site'] = array(60);
	$late = $edit('[]');
	pg_assert_same(false, $late['ok']);
	pg_assert_contains('do not reach it', $late['words_late']);
	pg_assert_false(isset($late['words_note']), 'and none are asked for');

	$edited = $edit('[{"op": "text"}]');
	pg_assert_true($edited['ok'] && isset($edited['words_late']), 'the edit went through, its words did not');
	pg_assert_false(isset($edit('[{"op": "text"}]', null)['words_late']), 'none were given');

	// A change that still puts it takes them along.
	$GLOBALS['plg']['changes'] = array(array('id' => 7, 'fields' => json_encode(array(array('name' => 'cover', 'to' => 'm1')))));
	$waits = $edit('[]');
	pg_assert_true($waits['ok'] && !isset($waits['words_late']));
	pg_assert_same(array(), $GLOBALS['plg']['kept']['second_seen'], 'and is checked again');
}
