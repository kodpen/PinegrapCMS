<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The folder rule (includes/fn/folder_hidden.php) is asked for the person who
 * asks, on both roads of a folder read: an assistant's, which has no calling
 * application, and an application's over the API with its owner. The functions
 * themselves run, on the world of tests/folder_hidden_test.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/folder_hidden_test.php');

/**
 * The folder reads of the API's own file for one person. Channel 1 is
 * public, 2 to 6 are not; folder 23 below channel 3's gets channel 9's, a
 * public one, in it (47), and folder 5 a room of nobody's.
 *
 * @param string $script PHP that fills $answers with $list(), $get(), $counts
 * @param int    $session the request's own person
 * @return array|null
 */
function folder_hidden_asker_test_run($script, $session = 1)
{
	$workspace = '';

	defined('PG_INIT_LOADED') || define('PG_INIT_LOADED', true);
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/file_readers.php');
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api_caller.php');
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/report_ai.php');
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_product_pictures.php');

	foreach (array('ws_viewer_answers_others', 'ws_answer_draws_on', 'ws_viewer_folder_open', 'ws_files_opened', 'ws_file_place_told', 'ws_file_told_to_others') as $name) {
		$workspace .= pg_test_function_source($name) . "\n";
	}

	$caller = "<?php\n" . pg_test_function_source('ws_api_placed');
	$run = folder_hidden_test_run($session, '
		define("PG_API_ENTRY", true);
		define("WORKSPACE_ENABLED", true);
		foreach (array("folder_level", "folder_order", "folder_archived", "folder_timestamp") as $column) { $run("ALTER TABLE folder ADD COLUMN $column INTEGER DEFAULT 0"); }
		$run("CREATE TABLE page (page_id INTEGER, page_folder INTEGER)");
		$run("INSERT INTO folder (folder_id, folder_parent, folder_name, folder_access_control_type) VALUES (47, 23, \'f47\', \'\')");
		$run("INSERT INTO ws_channels VALUES (9, \'public\', 47)");
		file_put_contents($box . "/includes/workspace/file_readers.php", ' . var_export("<?php\n" . $workspace, true) . ');
		file_put_contents($box . "/includes/workspace/api_caller.php", ' . var_export($caller, true) . ');
		file_put_contents($box . "/includes/workspace/frame.php", "<?php\n");
		file_put_contents($box . "/includes/workspace/api_claude.php", "<?php\n");
		function ws_viewer($user) { return array("id" => (int) $user["id"], "role" => $GLOBALS["roles"][$user["id"]], "member" => true); }
		function ws_channels_by_ids($ids) { $out = array(); foreach (db_items("SELECT id, kind FROM ws_channels WHERE id IN (" . implode(",", $ids) . ")") as $row) { $out[(int) $row["id"]] = $row; } return $out; }
		function ws_note_for($viewer, $id, $way) { return null; }
		function api_current_app() { return $GLOBALS["app"] ?? null; }
		function api_current_route() { return array("path" => "/folders"); }
		function ws_api_asked_key() { return ""; }
		function ws_api_claude_reader($viewer) { return isset($GLOBALS["place"]) ? array("answers_in" => $GLOBALS["place"]) + $viewer : $viewer; }
		function api_rows($sql) { return db_items($sql); }
		function api_row($sql) { return db_item($sql); }
		function api_value($sql) { return db_value($sql); }
		function api_time($time) { return null; }
		function api_ok_list($rows, $limit, $cursor, $total) { $GLOBALS["said"] = array("rows" => $rows, "total" => $total); }
		function api_ok($row) { $GLOBALS["said"] = $row; }
		function api_fail_not_found($what) { throw new Exception("not found"); }
		// The world has this one of the file already.
		eval(substr(str_replace(array("function api_folders_hidden_sql(", "dirname(dirname(__FILE__))"), array("function api_folders_hidden_sql_again(", "\$pg_dir . \'/includes/api\'"),
			file_get_contents($pg_dir . "/includes/api/resources/folders.php")), 5));
		$place = null;
		$ids = function () { $ids = array_map("intval", array_column($GLOBALS["said"]["rows"], "id")); sort($ids); return $ids; };
		$list = function ($owner, $params = array()) use ($ids) { api_folders_list_for($owner, $params + array("limit" => 100, "include_count" => 1)); return $ids(); };
		$get = function ($owner, $id) { try { api_folders_get_for($owner, array("id" => $id)); return $GLOBALS["said"]; } catch (Exception $refused) { return $refused->getMessage(); } };
		$answers = array();
		' . $script);

	return $run ? ($run['answers'] ?? null) : null;
}

function test_folder_read_of_an_assistant_is_made_for_the_one_who_asked()
{
	// The request's own person is in no room, whoever asks.
	$answers = folder_hidden_asker_test_run('
		foreach (array(1, 6) as $id) {
			$answers[$id] = array("list" => $list(array("id" => $id)), "total" => (int) $said["total"], "one" => $get(array("id" => $id), 12), "below" => $get(array("id" => $id), 22), "top" => $get(array("id" => $id), 2)["folders"]);
		}
		$answers["app"] = isset($app);
	');

	if ($answers === null) {
		return;
	}

	$shown = array(1, 2, 3, 4, 5, 11, 21, 35, 47);
	pg_assert_same($shown, $answers[1]['list'], 'no room of others, none below one');
	pg_assert_same(count($shown), $answers[1]['total'], 'nor counted');
	pg_assert_same(array('not found', 'not found'), array($answers[1]['one'], $answers[1]['below']), 'nor read by its number');
	pg_assert_same(3, $answers[1]['top'], 'nor counted in the folder above: a public channel\'s, the notes\' and a left one');
	pg_assert_true(in_array(12, $answers[6]['list'], true) && in_array(22, $answers[6]['list'], true), 'a member is told of it');
	pg_assert_same(array(12, 'f12'), array($answers[6]['one']['id'] ?? 0, $answers[6]['one']['name'] ?? ''));
	pg_assert_same(8, $answers[6]['top']);
	pg_assert_false($answers['app'], 'no calling application is made up');
}

function test_folder_read_of_an_application_is_made_for_its_owner()
{
	$answers = folder_hidden_asker_test_run('
		foreach (array(1, 6) as $id) {
			$app = array("owner" => array("id" => $id, "role" => 0));
			api_folders_list(array("limit" => 100));
			$answers[$id] = array("list" => $ids());
			try { api_folders_get(array("id" => 12)); $answers[$id]["one"] = $said["name"]; } catch (Exception $refused) { $answers[$id]["one"] = $refused->getMessage(); }
		}
		$place = array("alone" => false, "channel" => 0, "told" => 0, "outsider" => false);
		api_folders_list(array("limit" => 100));
		$answers["place"] = $ids();
	');

	if ($answers === null) {
		return;
	}

	pg_assert_same(array(1, 2, 3, 4, 5, 11, 21, 35, 47), $answers[1]['list']);
	pg_assert_same('not found', $answers[1]['one']);
	pg_assert_true(in_array(12, $answers[6]['list'], true));
	pg_assert_same('f12', $answers[6]['one']);
	pg_assert_same(array(1, 2, 3, 4, 5, 11, 21, 35, 47), $answers['place'], 'a member\'s application, its answer read by the whole team');
}

function test_folder_read_for_nobody_hides_every_room()
{
	$answers = folder_hidden_asker_test_run('
		foreach (array(0, 99) as $id) { $answers[] = $list(array("id" => $id)); }
		$answers[] = $list(array());
	');

	if ($answers === null) {
		return;
	}

	foreach ($answers as $list) {
		pg_assert_same(array(1, 2, 3, 4, 5, 35), $list, 'the public channel\'s too, and what lies below it');
	}

	$source = pg_test_function_source('pg_folder_rooms_refused');
	pg_assert_contains("(defined('USER_ID') ? (int) USER_ID : 0)", $source, 'a request with no person at all is nobody');
}

function test_folder_read_for_a_basic_user_out_of_the_rooms()
{
	$answers = folder_hidden_asker_test_run('
		$run("DELETE FROM aclfolder WHERE aclfolder_user = 9");
		$answers = $list(array("id" => 9));
	');

	if ($answers !== null) {
		pg_assert_same(array(1, 2, 3, 4, 5, 11, 21, 35, 47), $answers, 'no right on a room\'s folder is no way to its name');
	}
}

function test_folder_read_others_read_too_names_what_all_may_open()
{
	$answers = folder_hidden_asker_test_run('
		$place = function ($channel) { return array("alone" => false, "channel" => $channel, "told" => $channel, "outsider" => false); };
		$answers["alone"] = $list(array("id" => 6, "answers_in" => array("alone" => true) + $place(0)));
		$answers["in 2"] = $list(array("id" => 6, "answers_in" => $place(2)));
		$answers["in 1"] = $list(array("id" => 6, "answers_in" => $place(1)));
		$answers["task"] = $list(array("id" => 6, "answers_in" => $place(0)));
		$answers["flow"] = $list(array("id" => 6, "answers_in" => array("also" => array($place(1))) + $place(2)));
		$answers["both"] = $list(array("id" => 6, "both" => array("viewer" => ws_viewer(array("id" => 1)), "channel" => 3)));
		$answers["again"] = $list(array("id" => 6));
	');

	if ($answers === null) {
		return;
	}

	$rooms = function ($list) {
		return array_values(array_intersect($list, array(11, 12, 13, 14, 15, 16, 22)));
	};

	pg_assert_same(array(11, 12, 13, 14, 15, 16, 22), $rooms($answers['alone']), 'their own talk');
	pg_assert_same(array(11, 12, 22), $rooms($answers['in 2']), 'the channel it is written in and the public ones');
	pg_assert_same(array(11), $rooms($answers['in 1']), 'a public channel');
	pg_assert_same(array(11), $rooms($answers['task']), 'a task in no channel');
	pg_assert_same(array(11), $rooms($answers['flow']), 'a flow whose answer is read in a second place');
	pg_assert_same(array(11, 13), $rooms($answers['both']), 'a second person who is in none, but for the job\'s own channel');
	pg_assert_same(array(11, 12, 13, 14, 15, 16, 22), $rooms($answers['again']), 'one place\'s answer is not kept for another');
}

function test_folder_shown_below_a_hidden_one_does_not_name_it()
{
	$answers = folder_hidden_asker_test_run('
		$answers["public"] = $get(array("id" => 1), 47)["parent_id"];
		$answers["room"] = $get(array("id" => 1), 11)["parent_id"];
		$answers["asked"] = $list(array("id" => 1), array("parent_id" => 23));
		$answers["member"] = array($get(array("id" => 6), 47)["parent_id"], $list(array("id" => 6), array("parent_id" => 23)));
	');

	if ($answers === null) {
		return;
	}

	pg_assert_same(null, $answers['public']);
	pg_assert_same(2, $answers['room'], 'an ordinary one above is told');
	pg_assert_same(array(), $answers['asked'], 'a hidden folder asked for what it holds');
	pg_assert_same(array(23, array(47)), $answers['member']);
}

function test_folder_reads_of_an_assistant_hand_the_person_on()
{
	$route = pg_test_function_source('ws_report_ai_route_for');

	pg_assert_contains("array_intersect_key((array) \$asker, array('answers_in' => 1, 'both' => 1)) + \$owner;", $route, 'with the place the answer is read in');
	pg_assert_contains("pg_folders_hidden_sql('folder_id', \$viewer)", pg_test_function_source('ws_ai_content_rows'), 'search_records and read_record');
	pg_assert_contains('pg_folders_hidden_ids($viewer)', pg_test_function_source('ws_ai_pp_folders'), 'the folders that hold pictures');
}
