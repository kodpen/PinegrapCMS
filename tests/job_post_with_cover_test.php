<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a job that makes a post with its cover in one change
 * (assist_record_new.php, assist_picture.php, assist_words.php): a cover that
 * fails leaves the post, the cover given after the text, two posts in one
 * run, whose made file is open to the Site keeper, and what Undo takes along.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/workspace_flow_assist_record_new_test.php');
require_once(__DIR__ . '/workspace_assist_picture_more_test.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_words.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_waiting.php');
require_once(__DIR__ . '/helpers/source_reader.php');

function test_job_post_with_cover_files_kept()
{
	$bad = array();
	$ask = function ($files) use (&$bad) {
		foreach ($files as $name => $file) {
			if (in_array($file, $bad, true)) {
				return 'no ' . $file;
			}
		}

		return in_array('*', $bad, true) ? 'title: taken' : '';
	};

	pg_assert_same(array('files' => array('Cover' => 'm1'), 'left' => array(), 'error' => ''), ws_assist_rn_files_kept(array('Cover' => 'm1'), $ask));

	$bad = array('m9');
	pg_assert_same(array('files' => array(), 'left' => array('Cover' => 'no m9'), 'error' => ''), ws_assist_rn_files_kept(array('Cover' => 'm9'), $ask), 'the post stands with no cover');
	pg_assert_same(array('files' => array('Cover' => 'm1'), 'left' => array('Side' => 'no m9'), 'error' => ''), ws_assist_rn_files_kept(array('Side' => 'm9', 'Cover' => 'm1'), $ask), 'the good one stays');

	$bad = array('m9', '*');
	pg_assert_same('title: taken', ws_assist_rn_files_kept(array('Cover' => 'm9'), $ask)['error'], 'what the post itself is refused for is said');
}

function test_job_post_with_cover_files_read()
{
	pg_assert_same(array('Cover' => 'm1'), ws_assist_rn_files_read('{"Cover": "m1"}'));
	pg_assert_same(array('Cover' => 'm1'), ws_assist_rn_files_read(array('Cover' => 'm1')));
	pg_assert_same(array(), ws_assist_rn_files_read(null));
	pg_assert_same(array('' => 'm1'), ws_assist_rn_files_read('m1'));
}

// The text first, its cover after: the run may be cut between the two.
function test_job_post_with_cover_after_the_text()
{
	$begun = array('form' => 12, 'answers' => array('Title' => 'Spring fair', 'Text' => 'Come.'), 'files' => array('Side' => 'm1'));

	pg_assert_same(array('type' => 'record_new', 'files' => array('Cover' => 'm2', 'Side' => 'm1'), 'form' => 12, 'answers' => $begun['answers']),
		ws_assist_rn_args_on(array('type' => 'record_new', 'files' => array('Cover' => 'm2')), $begun));
	pg_assert_same(array('files' => array('Cover' => 'm2')), ws_assist_rn_args_on(array('files' => array('Cover' => 'm2')), null), 'nothing begun: its own check answers');
}

function test_job_post_with_cover_two_posts()
{
	$begun = array('form' => 12, 'answers' => array('Title' => 'Spring fair', 'Text' => 'Come.', 'Category' => ''));
	$other = array('form' => 12, 'answers' => array('Title' => 'Autumn fair', 'Text' => 'Come again.', 'Category' => ''));

	$sent = ws_assist_rn_args_on($other, $begun);
	pg_assert_contains('"Spring fair"', $sent['error'] ?? '', 'another post never lies over the first unasked');
	pg_assert_same($other + array('another' => true), ws_assist_rn_args_on($other + array('another' => true), $begun));
	pg_assert_same($other + array('another' => false), ws_assist_rn_args_on($other + array('another' => false), $begun));

	$corrected = array('form' => 12, 'answers' => array('Title' => 'Spring fair', 'Text' => 'Come at nine.'));
	pg_assert_same($corrected, ws_assist_rn_args_on($corrected, $begun), 'the same post corrected');
	pg_assert_true(!isset(ws_assist_rn_tool_args(array('type' => 'record_new', 'another' => true) + $other)['error']));
	pg_assert_contains('another', ws_assist_rn_tool_args(array('type' => 'product_new', 'another' => true, 'fields' => array('name' => 'A')))['error']);
}

function test_job_post_with_cover_first_post_steps_aside()
{
	$list = ws_assist_rn_aside(array('page:update:4' => 'p', 'record_new:create:new' => 'one'));
	pg_assert_same(array('page:update:4' => 'p', 'record_new:create:1' => 'one'), $list);
	pg_assert_same(array('page:update:4' => 'p', 'record_new:create:1' => 'one', 'record_new:create:2' => 'two'), ws_assist_rn_aside($list + array('record_new:create:new' => 'two')));
}

// A refused call leaves nothing of itself: half a proposal would refuse the
// corrected post as a second one.
function test_job_post_with_cover_refused_call_leaves_nothing()
{
	$half = array('record_new:create:new' => array('fields' => array('form' => 12)));
	$state = array('proposals' => array('tasks' => array('t'), 'changes' => $half), 'trial_changes' => $half, 'fields_refused' => array('record_new:create:new' => 1), 'seen' => array('page:4'));
	ws_assist_proposed_back($state, array('proposals' => array('tasks' => array('t'))));
	pg_assert_same(array('proposals' => array('tasks' => array('t')), 'seen' => array('page:4')), $state, 'nothing was proposed before');

	$fresh = array('proposals' => array('changes' => $half));
	ws_assist_proposed_back($fresh, array());
	pg_assert_same(array(), $fresh['proposals']['changes'] ?? array());

	$stood = array('page:update:4' => array('fields' => array('title' => 'A')));
	$state = array('proposals' => array('changes' => $stood + $half), 'trial_changes' => $stood + $half);
	ws_assist_proposed_back($state, array('proposals' => array('changes' => $stood), 'trial_changes' => $stood));
	pg_assert_same(array('proposals' => array('changes' => $stood), 'trial_changes' => $stood), $state, 'what stood before stands');

	foreach (array('ws_assist_rn_tool_run', 'ws_assist_fn_tool_run') as $tool) {
		$source = pg_test_function_source($tool);
		pg_assert_contains('$earlier = $state;', $source, $tool);
		pg_assert_contains('ws_assist_proposed_back($state, $earlier);', $source, $tool);
	}
}

function test_job_post_with_cover_said()
{
	pg_assert_same('', ws_assist_rn_left_said(array()));
	pg_assert_same('', ws_assist_rn_left_said(null));
	pg_assert_same(lang('A picture could not be added to the new record.') . ' Gone.', ws_assist_rn_left_said(array('a' => array('names' => array('Cover'), 'why' => 'Gone.'))));
	pg_assert_contains('2', ws_assist_rn_left_said(array('a' => array('why' => ''), 'b' => array('why' => ''))));
	pg_assert_true(ws_assist_rn_left_key(array('Title' => 'A')) !== ws_assist_rn_left_key(array('Title' => 'B')));
}

// A run that was to draw on a server that draws nothing.
function test_job_post_with_cover_the_server_drew_none()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_making_server.php');
	$bare = array('fields' => json_encode(array(array('name' => 'form', 'to' => 5), array('name' => 'files', 'to' => array()))));
	$with = array('fields' => json_encode(array(array('name' => 'files', 'to' => array('Cover' => 12)))));
	$words = 'Write one blog post and give it a cover image.';

	pg_assert_same(true, ws_assist_making_missed('engine', $words, array($with, $bare)));
	pg_assert_same(false, ws_assist_making_missed('', $words, array($bare)), 'it draws');
	pg_assert_same(false, ws_assist_making_missed('engine', $words, array($with)), 'a free photo took its place');
	pg_assert_same(false, ws_assist_making_missed('engine', $words, array()), 'nothing was written');
	pg_assert_same(false, ws_assist_making_missed('engine', 'Write one short announcement.', array($bare)), 'none was asked for');
	pg_assert_contains("ws_assist_making_missing_said(\$said['undrawn'] ?? '')", pg_test_function_source('ws_assist_words_renew'));
	pg_assert_contains("ws_assist_making_logo_said(\$said['no_logo'] ?? false)", pg_test_function_source('ws_assist_words_renew'));
	pg_assert_contains('=== PG_SITE_KEEPER_ID', pg_test_function_source('ws_assist_words_kept'));
}

// Every reason a cover is missing for has words of its own.
function test_job_post_with_cover_why_it_has_none()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_making_server.php');
	$bare = array(array('fields' => json_encode(array(array('name' => 'form', 'to' => 5)))));
	$with = array(array('fields' => json_encode(array(array('name' => 'files', 'to' => array('Cover' => 12))))));
	$words = 'Write one blog post and give it a cover image.';

	pg_assert_same('server', ws_assist_making_missing('engine', array(), $words, $bare));
	pg_assert_same('failed', ws_assist_making_missing('', array('making_refused' => 'failed'), $words, $bare));
	pg_assert_same('spent', ws_assist_making_missing('', array('making_refused' => 'spent'), $words, $bare));
	pg_assert_same('none', ws_assist_making_missing('', array(), $words, $bare), 'it never drew');
	pg_assert_same('none', ws_assist_making_missing('', array('making_refused' => 'failed', 'made' => array(array('n' => 1))), $words, $bare), 'a later drawing came out');
	pg_assert_same('', ws_assist_making_missing('', array('pictures_left' => array('a' => array('why' => 'Gone.'))), $words, $bare), 'told with its own reason');
	pg_assert_same('', ws_assist_making_missing('', array('making_refused' => 'failed'), $words, $with));
	pg_assert_same('', ws_assist_making_missing('', array(), 'Write one short announcement.', $bare));

	$said = array_map('ws_assist_making_missing_said', array('server', 'spent', 'failed', 'none'));
	pg_assert_same(4, count(array_unique(array_filter($said, 'strlen'))));
	pg_assert_same($said[0], ws_assist_making_missing_said(true), 'a run kept before the reasons');
	pg_assert_same('', ws_assist_making_missing_said(false) . ws_assist_making_missing_said(''));

	$run = pg_test_function_source('ws_assist_making_run');

	foreach (array('closed', 'spent', 'failed') as $why) {
		pg_assert_contains("ws_assist_making_refused_keep(\$job, '" . $why . "'", $run);
	}
}

// The reasons written for the assistant are not what people read.
function test_job_post_with_cover_the_reason_at_the_proposal()
{
	pg_assert_same('', ws_assist_rn_left_why(array()));
	$gone = ws_assist_rn_left_why(array('Cover' => ws_assist_picture_missing()));
	$other = ws_assist_rn_left_why(array('Cover' => 'Give a picture this job made. Nothing was proposed.'));
	pg_assert_true(($gone !== '') && ($other !== '') && ($gone !== $other));
	pg_assert_same(false, strpos($gone . $other, 'propose'));
	pg_assert_contains("ws_assist_rn_left_why(\$ready['left'])", pg_test_function_source('ws_assist_rn_tool_run'));
}

function test_job_post_with_cover_without_the_logo()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_making_server.php');
	$duty = function ($files) {
		return array('areas' => array('make' => 'apply') + ($files === null ? array() : array('files' => $files)));
	};
	$bare = array(array('fields' => json_encode(array(array('name' => 'form', 'to' => 5)))));
	$with = array(array('fields' => json_encode(array(array('name' => 'files', 'to' => array('Cover' => 12))))));

	pg_assert_same(true, ws_assist_making_logo_missed($duty('off'), 'Put our logo on the cover.', $with));
	pg_assert_same(true, ws_assist_making_logo_missed($duty(null), 'Kapağa logomuzu koy.', $with));
	pg_assert_same(false, ws_assist_making_logo_missed($duty('read'), 'Put our logo on the cover.', $with), 'it may read the files');
	pg_assert_same(false, ws_assist_making_logo_missed($duty('off'), 'Put our logo on the cover.', $bare), 'no cover at all');
	pg_assert_same(false, ws_assist_making_logo_missed(null, 'Put our logo on the cover.', $with));

	foreach (array('Write a post about catalogs.', 'A cover without a logo.', 'Kapak logosuz olsun.', 'No logo on it.', 'Ein Bild ohne Logo.') as $words) {
		pg_assert_same(false, ws_assist_making_logo_named($words), $words);
	}

	pg_assert_same('', ws_assist_making_logo_said(false));
	pg_assert_contains('Files: read', pg_test_function_source('ws_assist_making_logo_said'));
}

// A record that was refused and never proposed again: the job's words may
// still say that it is ready.
function test_job_post_with_cover_refused_record_said()
{
	pg_assert_same('', ws_assist_rn_refused_said(null));
	pg_assert_same(lang('A new record could not be made.'), ws_assist_rn_refused_said('record_new'));
	pg_assert_same(lang('A new product could not be made.'), ws_assist_rn_refused_said('product_new'));

	$run = pg_test_function_source('ws_assist_rn_tool_run');
	pg_assert_same(2, substr_count($run, "ws_assist_rn_refused_keep((int) \$job['id'], (string) (\$args['type'] ?? ''));") + substr_count($run, "ws_assist_rn_refused_keep((int) \$job['id'], 'record_new');"), 'every way out with an error');
	pg_assert_contains("ws_assist_rn_refused_keep((int) \$job['id'], '');", $run, 'one that is proposed takes the note away');
	pg_assert_same('', ws_assist_rn_refused_said(null, true));
	pg_assert_same(lang('One more proposal for a new record was not accepted.'), ws_assist_rn_refused_said('record_new', true));
	pg_assert_same(lang('One more proposal for a new product was not accepted.'), ws_assist_rn_refused_said('product_new', true));
	pg_assert_contains('ws_assist_rn_refused_said(', pg_test_function_source('ws_assist_words_renew'));

	// One left out as too many wait already is not made either.
	pg_assert_contains("ws_assist_rn_refused_keep((int) \$job['id'], (string) \$row['type']);", pg_test_function_source('ws_keeper_rows_kept'));
}

// The Site keeper reads no channel, so what its job made there is closed to it
// but for the files it made itself (m1 is, m2 is not).
function test_job_post_with_cover_keeper_uses_its_own_picture()
{
	workspace_assist_picture_site(array('closed' => array(10, 11), 'keeper' => true, 'own' => 10));
	pg_assert_same(array('Cover' => 'm1'), workspace_assist_picture_ask(array('Cover' => 'm1'), 'files', 'form')['value'] ?? null);
	pg_assert_same(array('error' => ws_assist_picture_missing()), workspace_assist_picture_ask(array('Cover' => 'm2'), 'files', 'form'));

	workspace_assist_picture_site(array('closed' => array(10), 'own' => 10));
	pg_assert_same(array('error' => ws_assist_picture_missing()), workspace_assist_picture_ask(array('Cover' => 'm1'), 'files', 'form'), 'a person stays held by what they may open');
}

// A cover that cannot be put as the job applies its own change.
function test_job_post_with_cover_fails_at_the_apply()
{
	$change = array('assist_job_id' => 7, 'record_type' => 'record_new', 'record_id' => 0, 'action' => 'create');
	$to = array('Cover' => array('id' => 'm1', 'name' => 'A picture', 'new' => 1));
	$laid = array('fields' => array(array('name' => 'files', 'to' => $to)), 'values' => array('answers' => array('Title' => 'A'), 'files' => $to));

	workspace_assist_picture_site(array('path' => __FILE__, 'applying' => true));
	$out = wapt_ws_assist_pictures_lay(array('id' => 3), $change, $laid);
	pg_assert_same(array(), $out['values']['files'] ?? null, 'made without it');
	pg_assert_same(array(), $out['fields'][0]['to'] ?? null);
	pg_assert_contains(lang('A picture could not be added to the new record.'), $out['said'] ?? '');
	pg_assert_same(array('files'), $GLOBALS['wapt']['left'][2] ?? null, 'the job says so');

	workspace_assist_picture_site(array('path' => __FILE__));
	pg_assert_true(isset(wapt_ws_assist_pictures_lay(array('id' => 3), $change, $laid)['error']), 'a person\'s press waits with the reason');

	workspace_assist_picture_site(array('path' => __FILE__, 'applying' => true, 'deciding' => 'person'));
	pg_assert_true(isset(wapt_ws_assist_pictures_lay(array('id' => 3), $change, $laid)['error']));
}

// The database paths, read from the source.
function test_job_post_with_cover_source()
{
	$lay = pg_test_function_source('ws_assist_pictures_lay');
	pg_assert_contains("ws_assist_applying() && !ws_assist_deciding()", $lay, 'only where nobody is there to press again');

	$closed = pg_test_function_source('ws_assist_made_closed');
	pg_assert_contains('pg_user_id_is_keeper', $closed);
	pg_assert_contains("f.user = '", $closed, 'its own file alone');
	pg_assert_contains("FROM ws_channels WHERE id = '", $closed, 'in the channel it reports to alone');

	foreach (array('ws_assist_picture_fields', 'ws_assist_picture_made', 'ws_assist_making_target', 'ws_assist_making_files') as $name) {
		pg_assert_contains('ws_assist_made_closed(', pg_test_function_source($name), $name);
	}

	pg_assert_contains('ws_assist_pictures_take_back(', pg_test_function_source('ws_change_write_record_new'), 'Undo takes the cover too');
	pg_assert_contains('ws_assist_picture_on_site($file)', pg_test_function_source('ws_assist_pictures_take_back'), 'one something shows stays');
}

/**
 * The readers of a drawn design's pictures, copied under the prefix jpwc_: the
 * files are 10 (m1), 20 (the 3D drawing beside a design), 30 (made by another
 * job) and 40 (somebody else's), all in the folder of the report channel.
 */
function job_post_with_cover_readers($keeper)
{
	$GLOBALS['jpwc'] = array('keeper' => $keeper, 'files' => array('m1.png' => 10, 'drawing.webp' => 20, 'other.png' => 30, 'theirs.png' => 40), 'own' => array(10, 20, 30), 'read' => null);

	if (function_exists('jpwc_ws_assist_making_files')) {
		return;
	}

	$answers = array(
		'ws_assist_made_done'       => 'return array(array("id" => "m1", "file_id" => 10));',
		'pg_file_refused'           => 'return $GLOBALS["jpwc"]["keeper"] || (func_get_arg(0) === 40);',
		'pg_user_id_is_keeper'      => 'return $GLOBALS["jpwc"]["keeper"];',
		'ws_ai_viewer'              => 'return array("id" => 3, "report_channel" => 5);',
		'db_value'                  => '$sql = func_get_arg(0); if (strpos($sql, "SELECT name") === 0) { return "m1.png"; } if (preg_match("/WHERE name = \'([^\']*)\'/", $sql, $m)) { return $GLOBALS["jpwc"]["files"][$m[1]] ?? ""; }
			return (preg_match("/f\\.id = \'(\\d+)\'/", $sql, $m) && in_array((int) $m[1], $GLOBALS["jpwc"]["own"], true)) ? "5" : "";',
		'ws_assist_gate'            => 'return "read";',
		'ws_channel'                => 'return array("id" => 5);',
		'ws_can_read_channel'       => 'return false;',
		'ws_talk_canvas_design_files' => 'return null;',
		'ws_talk_canvas_file_reader'  => 'return null;',
		'pg_file_local_copy'        => 'return $GLOBALS["jpwc"]["copy"] ?? "/copy/" . func_get_arg(0);',
		'pg_picture_load'           => '',
		'ws_canvas_open_doc'        => 'return (object) array("layers" => array((object) array("src" => "/drawing.webp"), (object) array("src" => "/theirs.png")));',
		'pg_file_versions_newest'   => 'return array("version_no" => 1);',
		'ws_canvas_drawings_settle' => 'return true;',
		'pg_picture_drawing_render' => '$GLOBALS["jpwc"]["read"] = array_map(func_get_arg(1), array("/drawing.webp", "/theirs.png", "/other.png")); return "";',
	);
	$copied = array('ws_assist_making_files', 'ws_assist_made_closed', 'ws_assist_drawing_settle');
	$code = '';

	foreach ($answers as $name => $body) {
		$code .= 'function jpwc_' . $name . '() { ' . $body . " }\n";
	}

	foreach ($copied as $name) {
		$code .= pg_test_function_source($name) . "\n";
	}

	eval(preg_replace('/(?<![A-Za-z0-9_\'"$>])(' . implode('|', array_merge($copied, array_keys($answers))) . ')\(/', 'jpwc_$1(', $code));
}

// A cover on a 3D drawing: the drawing's picture lies beside the design, in the
// folder of the channel the keeper reports to and may not open.
function test_job_post_with_cover_on_a_3d_drawing()
{
	job_post_with_cover_readers(true);
	$path = jpwc_ws_assist_making_files(array('channel_id' => 5), array(), array('id' => 3))['path'](array('/drawing.webp', '/theirs.png'));
	pg_assert_same('/copy/20', $path('/drawing.webp'), 'the drawing under the words');
	pg_assert_same('/copy/10', $path('/m1.png'), 'what the job made');
	pg_assert_same('', $path('/other.png'), 'a file of another job stays closed');
	pg_assert_same('', $path('/theirs.png'), 'and so does one somebody else made, though the design names it');

	jpwc_ws_assist_drawing_settle(array('id' => 10, 'folder' => 7), array('id' => 3));
	pg_assert_same(array('/copy/20', '', ''), $GLOBALS['jpwc']['read'], 'the full size is drawn under the words too');

	job_post_with_cover_readers(false);
	$path = jpwc_ws_assist_making_files(array('channel_id' => 5), array(), array('id' => 3))['path'](array('/drawing.webp', '/theirs.png'));
	pg_assert_same(array('/copy/20', '/copy/30', ''), array_map($path, array('/drawing.webp', '/other.png', '/theirs.png')), 'a person\'s own rights decide as before');
}

// The job's picture is no longer on the disk ('' from the storage, or a path
// nothing stands at): it is no picture to draw on, and PHP says nothing.
function test_job_post_with_cover_picture_file_gone()
{
	job_post_with_cover_readers(false);

	foreach (array('', '/nowhere/m1.png') as $copy) {
		$GLOBALS['jpwc']['copy'] = $copy;
		$files = jpwc_ws_assist_making_files(array('channel_id' => 5), array(), array('id' => 3));
		error_clear_last();
		pg_assert_same(null, $files['by_op'](array('file' => 'm1')), 'gone: ' . $copy);
		pg_assert_same(null, error_get_last(), 'no warning: ' . $copy);
	}

	job_post_with_cover_readers(false);
}
