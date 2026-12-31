<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the register of features easy to miss
 * (includes/fn/easy_to_miss.php): who sees a line and who does not, one line
 * a place, the sentence's rules, the link to the guide's recipe, the guide's
 * topic "Easy to miss", and the two places the first row stands at.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/php_run.php');
require_once(__DIR__ . '/helpers/language_map.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/agent_guide.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/agent_guide_easy_to_miss.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/easy_to_miss.php');

if (!defined('PATH')) {
	define('PATH', '/');
}

function easy_to_miss_test_yes($user)
{
	return true;
}

function easy_to_miss_test_no($user)
{
	return false;
}

function easy_to_miss_test_staff($user)
{
	return $user['role'] < 3;
}

function easy_to_miss_test_row($over = array())
{
	return $over + array(
		'id'     => 'one',
		'places' => array('upload_window'),
		'shown'  => 'easy_to_miss_test_yes',
		'line'   => 'One thing & what it gives.',
		'recipe' => 'content/translated-picture',
		'link'   => null
	);
}

// Every row: its keys, places the register knows, a test and a recipe that
// are there, one plain sentence.
function test_easy_to_miss_rows_are_whole()
{
	$registry = pg_agent_guide_registry();
	$places = pg_easy_to_miss_places();
	$ids = array();

	pg_assert_true(count(pg_easy_to_miss()) > 0, 'the register has a row');

	foreach (pg_easy_to_miss() as $row) {
		$ids[] = $row['id'];

		pg_assert_same(array('id', 'places', 'shown', 'line', 'recipe', 'link'), array_keys($row), $row['id'] . ': keys');
		pg_assert_same(1, preg_match('/^[a-z_]+$/', $row['id']), $row['id'] . ': id');
		pg_assert_true(count($row['places']) > 0, $row['id'] . ': a place');

		foreach ($row['places'] as $place) {
			pg_assert_true(isset($places[$place]), $row['id'] . ': the place ' . $place);
		}

		pg_assert_true(function_exists($row['shown']), $row['id'] . ': its test ' . $row['shown']);
		pg_assert_true(pg_agent_guide_about($registry, $row['recipe']) !== null, $row['id'] . ': its recipe ' . $row['recipe']);
		pg_assert_true((strlen($row['line']) > 0) && (strlen($row['line']) <= 200), $row['id'] . ': ' . strlen($row['line']) . ' characters');
		pg_assert_same(1, preg_match('/^[^.!?<>]+\.\z/', $row['line']), $row['id'] . ': one sentence without markup');
	}

	pg_assert_same($ids, array_values(array_unique($ids)), 'an id once');
}

// The sentence says what a thing gives and orders nobody, and every language
// the panel ships has it.
function test_easy_to_miss_lines_order_nobody_and_are_translated()
{
	$orders = array(
		'en' => '/\b(must|always|never|remember|should|please|read|open the|use the)\b/i',
		'tr' => '/(meli|malı)|\b(her zaman|asla|unutma\w*|lütfen)\b/iu',
		'de' => '/\b(müssen|muss|immer|nie|niemals|bitte|sollten|sollen)\b/iu',
		'es' => '/\b(debe|deben|siempre|nunca|recuerde|por favor)\b/iu',
		'fr' => '/\b(devez|doit|toujours|jamais|veuillez|pensez)\b/iu'
	);

	$words = array('How it is done');

	foreach (pg_easy_to_miss() as $row) {
		$words[] = $row['line'];

		if ($row['link']) {
			$words[] = $row['link']['label'];
		}

		pg_assert_same(0, preg_match($orders['en'], $row['line']), $row['id'] . ': no word of an order');
	}

	foreach (array('tr', 'de', 'es', 'fr') as $code) {
		$map = pg_test_language_map($code);

		foreach ($words as $key) {
			pg_assert_true(isset($map[$key]) && ($map[$key] !== '') && ($map[$key] !== $key), $code . ': ' . $key);
			pg_assert_same(0, preg_match($orders[$code], (string)($map[$key] ?? '')), $code . ': no word of an order in ' . $key);
		}
	}
}

// One line a place: the first row whose test says yes. Nobody signed in, no
// row, whatever a test would say.
function test_easy_to_miss_first_shown_row_of_a_place()
{
	$staff = array('id' => 4, 'role' => 2);
	$rows = array(
		easy_to_miss_test_row(array('id' => 'off', 'shown' => 'easy_to_miss_test_no')),
		easy_to_miss_test_row(array('id' => 'staff', 'shown' => 'easy_to_miss_test_staff')),
		easy_to_miss_test_row(array('id' => 'all', 'places' => array('upload_window', 'picker_upload')))
	);

	$at = function ($place, $user) use ($rows) {
		$row = pg_easy_to_miss_row($place, $user, $rows);

		return $row ? $row['id'] : null;
	};

	pg_assert_same('staff', $at('upload_window', $staff), 'the first shown, not the one switched off');
	pg_assert_same('all', $at('upload_window', array('id' => 5, 'role' => 3)), 'a user without the right gets the next');
	pg_assert_same('all', $at('picker_upload', $staff), 'only the rows of the place');
	pg_assert_same(null, $at('somewhere', $staff), 'a place without a row');

	foreach (array(null, false, array(), array('role' => 0), array('id' => 0, 'role' => 0)) as $nobody) {
		pg_assert_same(null, $at('picker_upload', $nobody), 'nobody signed in');
	}

	pg_assert_same('', pg_easy_to_miss_line_html('upload_window', null), 'no line while signed out');
	pg_assert_same(array(), pg_easy_to_miss_shown(null, $rows), 'nor in the guide');
}

// The sentence, the way to the steps for whoever is listed the recipe's
// topic, then the row's own link.
function test_easy_to_miss_line_markup()
{
	if (!defined('SOFTWARE_DIRECTORY')) {
		pg_assert_true(function_exists('pg_easy_to_miss_html'));
		return;
	}

	$steps = '<a href="' . h(pg_agent_guide_url('content/translated-picture')) . '" target="_blank" rel="noopener">' . h(lang('How it is done')) . '</a>';
	$sentence = h(lang('One thing & what it gives.'));

	$line = pg_easy_to_miss_html(easy_to_miss_test_row(), array('start', 'content'));
	pg_assert_contains($sentence . ' ' . $steps, $line, 'the sentence, then the steps');
	pg_assert_same(1, substr_count($line, '<a '), 'no link of its own');
	pg_assert_same(1, preg_match('/^<p class="form-text[^"]*">.*<\/p>\z/s', $line), 'one help line');
	pg_assert_same(0, preg_match('/visually-hidden|d-none|\shidden|title=|aria-label=|data-|alert/', $line), 'nothing hidden, nothing in an attribute');

	$plain = pg_easy_to_miss_html(easy_to_miss_test_row(), array('start'));
	pg_assert_contains($sentence, $plain, 'the sentence stays');
	pg_assert_false(strpos($plain, '<a ') !== false, 'no link to a topic the viewer is not listed');

	$linked = pg_easy_to_miss_html(easy_to_miss_test_row(array('link' => array('label' => 'Files', 'url' => 'view_folders.php?a=1&b=2'))), array('content'));
	pg_assert_true(strpos($linked, $steps) < strpos($linked, 'view_folders.php?a=1&amp;b=2'), 'the row\'s own link last');
}

// The guide's topics are worked out once, and again as soon as the account's
// rights or the modules change, or their time is over.
function test_easy_to_miss_topics_are_kept_until_a_right_changes()
{
	$out = pg_test_php_run('
		define("PG_FUNCTIONS_DIR", $pg_dir);
		$modules = array(); $works = 0; $forms = false; $_SESSION = array();
		function pg_agent_guide_modules_on() { return $GLOBALS["modules"]; }
		function pg_agent_guide_panel_listed($user) { $GLOBALS["works"]++; return array("start", "role" . $user["role"]); }
		require $pg_dir . "/includes/fn/easy_to_miss.php";
		$user = function ($role) { return array("id" => 4, "role" => $role, "manage_forms" => $GLOBALS["forms"], "last_seen" => $GLOBALS["works"]); };
		$seen = array();
		$ask = function ($role) use ($user, &$seen) { $seen[] = array(pg_easy_to_miss_listed($user($role))[1], $GLOBALS["works"]); };
		$ask(2); $ask(2); $ask(3); $modules = array("erp"); $ask(3); $ask(3);
		$forms = true; $ask(3); $_SESSION["pg_easy_to_miss_topics"]["until"] = time() - 1; $ask(3);
		$_SESSION["pg_easy_to_miss_topics"] = "broken"; $ask(3);
		echo json_encode($seen);
	');

	if ($out === null) {
		pg_assert_true(true, 'PHP cannot be started again');
		return;
	}

	pg_assert_same(array(array('role2', 1), array('role2', 1), array('role3', 2), array('role3', 3), array('role3', 3), array('role3', 4), array('role3', 5), array('role3', 6)), $out);
}

// The first row's test: a language a picture is drawn in and the right to
// edit a file in the canvas, both the feature's own. A site of one language
// is answered without loading the picture files.
function test_easy_to_miss_translated_picture_follows_the_feature()
{
	$rows = pg_easy_to_miss();

	pg_assert_same('translated_picture', $rows[0]['id']);
	pg_assert_same(array('upload_window', 'picker_upload'), $rows[0]['places']);
	pg_assert_same('content/translated-picture', $rows[0]['recipe']);
	pg_assert_same(null, $rows[0]['link']);

	$out = pg_test_php_run('
		define("PG_FUNCTIONS_DIR", $pg_dir);
		$languages = array(); $drawn = true; $loads = 0;
		function pg_tr_languages() { return $GLOBALS["languages"]; }
		function pg_picture_load() { $GLOBALS["loads"]++; }
		function pg_image_editor_text_languages() { return $GLOBALS["drawn"]; }
		function pg_image_editor_files_edit($user) { return $user["role"] < 3; }
		require $pg_dir . "/includes/fn/easy_to_miss.php";
		$staff = array("id" => 4, "role" => 2);
		$seen = array();
		$ask = function ($user) { return count(pg_easy_to_miss_shown($user)); };
		$seen["one language"] = $ask($staff); $seen["loads"] = $loads;
		$languages = array("de" => array());
		$seen["staff"] = $ask($staff);
		$seen["no edit right"] = $ask(array("id" => 5, "role" => 3));
		$seen["signed out"] = $ask(null);
		$drawn = false;
		$seen["right to left alone"] = $ask($staff);
		echo json_encode($seen);
	');

	if ($out === null) {
		pg_assert_true(true, 'PHP cannot be started again');
		return;
	}

	pg_assert_same(array('one language' => 0, 'loads' => 0, 'staff' => 1, 'no edit right' => 0, 'signed out' => 0, 'right to left alone' => 0), $out);
}

// The guide's topic: a section a row the viewer sees, or one line saying
// that there is none; listed to every caller.
function test_easy_to_miss_topic()
{
	$rows = pg_easy_to_miss();
	$text = '';

	foreach (pg_agent_guide_easy_to_miss_build($rows) as $section) {
		$text .= pg_agent_guide_section_text($section, array());
	}

	foreach ($rows as $row) {
		pg_assert_contains('(#' . $row['id'] . ')', $text);
		pg_assert_contains('- ' . $row['line'] . "\n", $text);
		pg_assert_contains('- Recipe: ' . $row['recipe'] . "\n", $text);

		foreach ($row['places'] as $place) {
			pg_assert_contains(pg_easy_to_miss_places()[$place], $text, $place);
		}
	}

	$sizes = pg_agent_guide_sizes();
	pg_assert_true(strlen($text) <= $sizes['topic'] - 200, 'every row is ' . strlen($text) . ' bytes');

	$none = pg_agent_guide_easy_to_miss_build(array());
	pg_assert_same(1, count($none));
	pg_assert_same(1, count($none[0]['lines']), 'no row, one line');

	$registry = pg_agent_guide_registry();
	pg_assert_same('Easy to miss', $registry['easy_to_miss']['title']);
	pg_assert_true(in_array('easy_to_miss', pg_agent_guide_listed($registry, array(), array()), true), 'listed to every caller');
	pg_assert_contains('easy_to_miss', pg_agent_guide_topic_text($registry, 'start', array()), 'start names it');
}

// The labels the topic names a place by are the ones on the screens.
function test_easy_to_miss_places_are_named_by_their_labels()
{
	$places = pg_easy_to_miss_places();

	pg_assert_contains('"Upload Files or Folders"', $places['upload_window']);
	pg_assert_contains("lang('Upload Files or Folders')", (string)file_get_contents(PG_FUNCTIONS_DIR . '/view_folders.php'));
	pg_assert_contains('"Upload"', $places['picker_upload']);
	pg_assert_contains("'Upload'", (string)file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/picker.php'));
}

// The two places: the Upload window's line under its status line, away in the
// backup folder; the picker's with the answer of a stored picture.
function test_easy_to_miss_places_are_wired()
{
	$explorer = (string)file_get_contents(PG_FUNCTIONS_DIR . '/view_folders.php');
	$status = strpos($explorer, "echo \$explorer_cloud['status'];");
	$line = strpos($explorer, 'echo $explorer_easy_to_miss;');

	pg_assert_true(($status !== false) && ($line !== false) && ($status < $line) && ($line < strpos($explorer, 'id="upload_limit_note"')), 'under the status line');
	pg_assert_contains("pg_easy_to_miss_line_html('upload_window', \$user)", $explorer);
	pg_assert_contains('#pg_cloud_status, #upload_dropzone .pg-easy-to-miss', $explorer, 'the backup folder takes no picture');

	$picker = (string)file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/picker.php');
	pg_assert_contains("pg_easy_to_miss_line_html('picker_upload', \$user)", $picker);
	pg_assert_same('', pg_picker_upload_line('pdf', array('id' => 4, 'role' => 0)), 'a stored file that is no picture');

	$script = (string)file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_picker.js');
	pg_assert_contains('uploadsLine(', $script);
}

// The recipe is named to a reader whose guide lists its topic; another one
// reads the sentence and the places alone.
function test_easy_to_miss_topic_names_a_recipe_that_opens()
{
	$section = pg_agent_guide_easy_to_miss_build(pg_easy_to_miss())[0];

	pg_assert_contains('Recipe: content/translated-picture', pg_agent_guide_section_text($section, array(), null, array('start', 'content', 'easy_to_miss')));

	$text = pg_agent_guide_section_text($section, array(), null, array('start', 'easy_to_miss'));
	pg_assert_contains('Shown in the panel: ', $text);
	pg_assert_same(false, strpos($text, 'Recipe'), 'no recipe that answers not found');
}
