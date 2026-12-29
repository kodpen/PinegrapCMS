<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the values an option of a form field had before its present one
 * (includes/fn/form_option_names.php): who writes a field's options, how a
 * renamed option is told from a new one, what the save keeps and says, and
 * every reader that names an option by its value.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_summary.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/submitted_form_list.php');
require_once(PG_FUNCTIONS_DIR . '/includes/forms/submitted_form_form.php');
require_once(PG_FUNCTIONS_DIR . '/includes/forms/field_form.php');
require_once(__DIR__ . '/helpers/php_run.php');

// Options from "value" or "value|label" texts, with a key where one is given.
function _test_option_list($texts, $keys = array())
{
	$list = array();

	foreach ($texts as $i => $text) {
		$parts = explode('|', $text);
		$list[] = array('value' => $parts[0], 'label' => $parts[1] ?? $parts[0]) + (isset($keys[$i]) ? array('key' => $keys[$i]) : array());
	}

	return $list;
}

// What a save with element ids keeps: today's value => its earlier ones.
function _test_option_plan($before, $after, $keys_before, $keys_after, $earlier = array())
{
	$stored = _test_option_list($before);
	$list = _test_option_list($after, $keys_after);
	$plan = pg_cf_option_names_plan($stored, $list, pg_cf_kept_choices($stored, $list, $keys_before), $earlier);
	$plan['earlier'] = array_column($plan['earlier'], 'was', 'is');

	return $plan;
}

// ── The writers ───────────────────────────────────────────────────────

// Whoever writes a field's options goes through the one function, or copies
// rows as they are. A new writer fails this: it calls the function too.
function test_option_names_every_writer_of_options_is_known()
{
	$writers = array();
	$root = realpath(PG_FUNCTIONS_DIR);

	foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS)) as $file) {
		if (($file->getExtension() !== 'php') || (strpos($file->getPathname(), 'local') !== false)) {
			continue;
		}

		$source = (string) file_get_contents($file->getPathname());

		if ((strpos($source, 'form_field_options') !== false)
			&& preg_match('/(INSERT\s+(IGNORE\s+)?INTO|REPLACE\s+INTO|UPDATE)\s+`?form_field_options|(insert\w*|_row)\(\s*[\'"]form_field_options/i', $source)) {
			$writers[] = str_replace('\\', '/', substr($file->getPathname(), strlen($root) + 1));
		}
	}

	sort($writers);
	pg_assert_same(array(
		'includes/fn/custom_form.php',        // the copier of whole rows
		'includes/fn/list_rows_replace.php',  // for the design's writer, Create Field and Edit Field
		'includes/fn/variant_set_copy.php',   // whole rows of a variant set's template
	), $writers);

	$body = function ($file, $function) use ($root) {
		$source = (string) file_get_contents($root . '/' . $file);
		$start = (int) strpos($source, 'function ' . $function . '(');

		return substr($source, $start, (int) strpos($source, "\n}", $start) - $start);
	};

	foreach (array('includes/fn/custom_form.php' => 'pg_cf_write_field_options', 'includes/forms/field_form.php' => 'pg_field_form_save_options') as $file => $function) {
		$text = $body($file, $function);
		$call = strpos($text, 'pg_cf_save_option_names(');
		$writes = strpos($text, ($function === 'pg_cf_write_field_options') ? 'DELETE FROM form_field_options' : 'pg_form_field_choices_replace(');
		pg_assert_true(($call !== false) && ($call < $writes), $function . '() keeps the names before the options go');
	}

	pg_assert_contains('pg_cf_option_notes()', (string) file_get_contents($root . '/includes/designer_screen.php'), 'the designer says it');
	pg_assert_contains('pg_field_form_option_notices(', (string) file_get_contents($root . '/edit_field.php'), 'Edit Field says it');
	pg_assert_contains('pg_cf_option_notes()', $body('includes/fn/page_copy_parts.php', 'pg_page_copy_form_onto'), 'a release bundle logs it');
}

// ── Which option is which ─────────────────────────────────────────────

function test_option_names_a_renamed_option_keeps_its_values()
{
	$keys = array('sd_1', 'sd_2', 'sd_3');
	$first = _test_option_plan(array('Istanbul', 'Ankara', 'Izmir'), array('İstanbul', 'Ankara', 'İzmir'), $keys, $keys);
	pg_assert_same(array('İstanbul' => array('Istanbul'), 'İzmir' => array('Izmir')), $first['earlier']);
	pg_assert_same(array('Istanbul' => 'İstanbul', 'Izmir' => 'İzmir'), $first['renamed']);

	$second = _test_option_plan(array('İstanbul', 'Ankara'), array('Ankara', 'Constantinople'), array('sd_1', 'sd_2'), array('sd_2', 'sd_1'),
		array(array('is' => 'İstanbul', 'was' => array('Istanbul'))));
	pg_assert_same(array('Constantinople' => array('İstanbul', 'Istanbul')), $second['earlier'], 'the latest first, wherever the option stands');

	$back = _test_option_plan(array('İstanbul'), array('Istanbul'), array('sd_1'), array('sd_1'), array(array('is' => 'İstanbul', 'was' => array('Istanbul'))));
	pg_assert_same(array('Istanbul' => array('İstanbul')), $back['earlier'], 'named back: the value of today is no earlier one');

	$kept = _test_option_plan(array('İstanbul|x'), array('İstanbul|y'), array(), array(), array(array('is' => 'İstanbul', 'was' => array('Istanbul'))));
	pg_assert_same(array(array('İstanbul' => array('Istanbul')), array()), array($kept['earlier'], $kept['renamed']), 'a new label over the same value is no rename');
}

function test_option_names_two_options_that_swap_do_not_mix()
{
	$keys = array('sd_1', 'sd_2');
	$swap = _test_option_plan(array('A', 'B'), array('B', 'A'), $keys, $keys);
	pg_assert_same(array(array(), array(), array('A', 'B')), array($swap['earlier'], $swap['renamed'], $swap['moved']),
		'each text is the option\'s that has it now, and the save says so');

	$with = _test_option_plan(array('A', 'B'), array('B', 'A'), $keys, $keys,
		array(array('is' => 'A', 'was' => array('A0')), array('is' => 'B', 'was' => array('B0'))));
	pg_assert_same(array('B' => array('A0'), 'A' => array('B0')), $with['earlier'], 'what only one of them had goes with it');

	$chain = _test_option_plan(array('A', 'B'), array('B', 'C'), $keys, $keys);
	pg_assert_same(array(array('B' => array('A')), array('B')), array($chain['earlier'], $chain['moved']), 'A became B while B became C: "B" is the one that has it');

	$field = array('type' => 'radio button', 'rules' => json_encode(array('earlier' => array())));
	$bars = pg_form_summary_choice(_test_option_list(array('B', 'A')), array(array('answer' => 'A', 'answers' => 7), array('answer' => 'B', 'answers' => 3)), 10, null, pg_cf_option_earlier($field));
	pg_assert_same(array('A' => 7, 'B' => 3), array_column($bars, 'count', 'value'), 'every answer in one bar, under the text it was given');
}

function test_option_names_a_text_taken_by_another_option_leaves_the_first()
{
	$earlier = array(array('is' => 'İstanbul', 'was' => array('Istanbul', 'Stamboul')));
	$plan = _test_option_plan(array('İstanbul'), array('İstanbul', 'Istanbul'), array('sd_1'), array('sd_1', 'sd_9'), $earlier);
	pg_assert_same(array(array('İstanbul' => array('Stamboul')), array('Istanbul')), array($plan['earlier'], $plan['moved']));

	$two = _test_option_plan(array('A|x', 'A|y'), array('B|x', 'C|y'), array('sd_1', 'sd_2'), array('sd_1', 'sd_2'));
	pg_assert_same(array(array(), array('A')), array($two['earlier'], $two['lost']), 'one value of two options, both renamed: neither has it');
}

function test_option_names_one_gone_and_one_new_is_no_rename()
{
	$stored = _test_option_list(array('Istanbul', 'Ankara'));
	$keys = array('sd_1', 'sd_2');

	pg_assert_same(array(1 => 1), pg_cf_kept_choices($stored, _test_option_list(array('Bursa', 'Ankara'), array('sd_7', 'sd_2')), $keys), 'another element is another option');
	pg_assert_same(array(1 => 1), pg_cf_kept_choices($stored, _test_option_list(array('Bursa', 'Ankara')), $keys), 'without an id nothing is guessed from the place');

	$new = _test_option_list(array('Bursa', 'Ankara'), $keys);
	$new[0]['choice'] = array('from' => null);
	pg_assert_same(array(1 => 1), pg_cf_kept_choices($stored, $new, $keys), 'an id used again for an option the editor calls new');
	pg_assert_same(array(1 => 1), pg_cf_kept_choices($stored, _test_option_list(array('X', 'Ankara', 'Y'), array('sd_1', 'sd_2', 'sd_1')), $keys), 'an id two options have');
	pg_assert_same(array(0 => 0, 1 => 1), pg_cf_kept_choices($stored, _test_option_list(array('ist|Istanbul', 'Ankara'))), 'the same label once on both sides is the same option');
}

function test_option_names_shape_and_limits()
{
	$many = array();
	for ($i = 1; $i <= 30; $i++) {
		$many = pg_cf_option_names_plan(array(array('value' => 'L' . ($i - 1))), array(array('value' => 'L' . $i)), array(0 => 0), $many)['earlier'];
	}
	pg_assert_same(array('L29', 'L10', 20), array($many[0]['was'][0], end($many[0]['was']), count($many[0]['was'])), 'the latest twenty');

	$big = array();
	for ($i = 0; $i < 200; $i++) {
		$big[] = array('is' => 'now ' . $i, 'was' => array_map(function ($n) use ($i) { return str_repeat('ş', 60) . $i . '-' . $n; }, range(1, 20)));
	}
	$clean = pg_cf_option_earlier_clean($big);
	pg_assert_true(strlen(json_encode($clean, JSON_UNESCAPED_UNICODE)) <= 40000, 'the column holds it');
	pg_assert_same(200, count($clean));
	pg_assert_same($big[5]['was'][0], $clean[5]['was'][0], 'the oldest leave first');

	pg_assert_same(array(array('is' => '1', 'was' => array('0'))), pg_cf_option_earlier_clean(array(array('is' => 1, 'was' => array(0, '0', 1, '', array('x'))), array('is' => 'x'), 'y')));
	pg_assert_same(null, pg_cf_rules_json(array('earlier' => array(array('is' => 'a', 'was' => array('b'))), 'option_keys' => array('sd_1')), 'text box'), 'a text box has no options');
	pg_assert_same('{"earlier":[{"is":"a","was":["b"]}],"option_keys":["sd_1"]}',
		pg_cf_rules_json(array('earlier' => array(array('is' => 'a', 'was' => array('b'))), 'option_keys' => array('sd_1')), 'pick list'));

	$carried = pg_cf_other_keep_earlier(array('earlier' => array(array('is' => 'x', 'was' => array('forged')))), 'pick list',
		array('type' => 'radio button', 'rules' => '{"earlier":[{"is":"a","was":["b"]}]}'));
	pg_assert_same(array('earlier' => array(array('is' => 'a', 'was' => array('b')))), $carried, 'the stored row says them, never the design');
}

// ── The lines of Edit Field ───────────────────────────────────────────

function test_option_names_lines_followed_in_the_browser()
{
	$node = trim((string) @shell_exec('command -v node 2>/dev/null'));

	if ($node === '') {
		return;
	}

	$script = 'global.window = {}; require(' . json_encode(PG_FUNCTIONS_DIR . '/assets/js/pg_option_lines.js') . ');
		function run(steps) { var l = steps[0].split("\n"), w = l.slice(); steps.slice(1).forEach(function (s) { var n = s.split("\n"); w = window.PGOptionLines.follow(l, w, n); l = n; }); return w; }
		console.log(JSON.stringify([
			run(["Istanbul\nAnkara", "stanbul\nAnkara", "İstanbul\nAnkara"]),
			run(["Istanbul\nAnkara", "Istanbul\n\nAnkara", "Istanbul\nBursa\nAnkara"]),
			run(["Istanbul\nAnkara", "Ankara", "Ankara\n", "Ankara\nBursa"]),
			run(["A\nB\nC", "A\nB2\nC", "B2\nA\nC"]),
			run(["A\nB", "X\nY"])
		]));';
	$file = tempnam(sys_get_temp_dir(), 'pgjs');
	file_put_contents($file, $script);
	$out = json_decode((string) shell_exec(escapeshellarg($node) . ' ' . escapeshellarg($file) . ' 2>&1'), true);
	unlink($file);

	pg_assert_same(array('Istanbul', 'Ankara'), $out[0], 'a line whose text is typed over is itself');
	pg_assert_same(array('Istanbul', null, 'Ankara'), $out[1], 'a line put in is new');
	pg_assert_same(array('Ankara', null), $out[2], 'one taken out and one typed at the end are two');
	pg_assert_same(array('B', 'A', 'C'), $out[3], 'moved after it was renamed');
	pg_assert_same(array(null, null), $out[4], 'two lines pasted over two: nothing is guessed');
}

function test_option_names_posted_lines()
{
	$lines = pg_field_form_option_lines("İstanbul\r\n\r\nBursa|16|on\r\nAnkara", json_encode(array('Istanbul', '', null, 'Ankara|06')));
	pg_assert_same(array(array('from' => array('label' => 'Istanbul', 'value' => 'Istanbul')), array('from' => null), array('from' => array('label' => 'Ankara', 'value' => '06'))), array_column($lines, 'choice'));

	foreach (array('', 'x', '["Istanbul"]', '{"a":1}') as $were) {
		pg_assert_same(array(), array_column(pg_field_form_option_lines("A\nB\nC", $were), 'choice'), 'not followed: ' . $were);
	}
}

// ── The writers against a small database ──────────────────────────────

// Runs $calls over SQLite; each answers the rules and the notes after it.
function _test_option_run($rules, $calls)
{
	return pg_test_php_run('
		if (!class_exists("PDO") || !in_array("sqlite", PDO::getAvailableDrivers(), true)) { echo "null"; exit; }
		define("PG_FUNCTIONS_DIR", $pg_dir);
		define("PG_TEST_NOW", 1);
		$pdo = new PDO("sqlite::memory:");
		$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
		$pdo->exec("CREATE TABLE form_fields (id INTEGER PRIMARY KEY, page_id INT, form_type TEXT, name TEXT, label TEXT, type TEXT, rules TEXT)");
		$pdo->exec("CREATE TABLE form_data (id INTEGER PRIMARY KEY, form_id INT, form_field_id INT, data TEXT)");
		$pdo->exec("CREATE TABLE page (page_id INT, page_name TEXT)");
		$pdo->exec("CREATE TABLE form_list_view_filters (page_id INT, form_field_id INT, value TEXT)");
		$pdo->exec("CREATE TABLE form_field_options (id INTEGER PRIMARY KEY, page_id INT, product_id INT, form_field_id INT, label TEXT, value TEXT,
			email_address TEXT DEFAULT \'\', default_selected INT, sort_order INT, target_form_field_id INT DEFAULT 0, upload_folder_id INT DEFAULT 0)");
		$pdo->exec("CREATE TABLE target_options (id INTEGER PRIMARY KEY, page_id INT, trigger_form_field_id INT, trigger_option_id INT, value TEXT)");
		$pdo->exec("INSERT INTO form_fields VALUES (1, 3, \'custom\', \'city\', \'Your <b>city</b>\', \'pick list\', " . $pdo->quote(' . var_export($rules, true) . ') . "),
			(2, 3, \'custom\', \'shore\', \'Shore\', \'text box\', \'{\"shown_when\":{\"field\":\"City\",\"answers\":[\"Istanbul\"]}}\'),
			(3, 3, \'custom\', \'country\', \'Country\', \'pick list\', NULL)");
		$pdo->exec("INSERT INTO form_field_options (id, page_id, form_field_id, label, value, email_address, sort_order, target_form_field_id) VALUES
			(1, 3, 1, \'Istanbul\', \'Istanbul\', \'ist@example.test\', 1, 0), (2, 3, 1, \'Ankara\', \'Ankara\', \'ank@example.test\', 2, 0), (3, 3, 3, \'TR\', \'TR\', \'\', 1, 1)");
		$pdo->exec("INSERT INTO target_options VALUES (1, 3, 3, 3, \'Istanbul\'), (2, 3, 3, 3, \'Ankara\')");
		$pdo->exec("INSERT INTO form_data VALUES (1, 1, 1, \'Istanbul\'), (2, 2, 1, \'Ankara\')");
		$pdo->exec("INSERT INTO page VALUES (9, \'places\')");
		$pdo->exec("INSERT INTO form_list_view_filters VALUES (9, 1, \'Istanbul\')");
		class db { public static $con = null; }
		function e($value) { return str_replace("\'", "\'\'", (string) $value); }
		function h($value) { return htmlspecialchars((string) $value); }
		function lang($text) { if (!is_array($text)) return $text; $s = $text["string"]; foreach ((array) $text["vars"] as $i => $v) $s = str_replace("{var:" . ($i + 1) . "}", $v, $s); return $s; }
		function escape_like($value) { return $value; }
		function db($sql) { global $pdo; return $pdo->query(str_replace("AS BINARY)", "AS BLOB)", $sql)); }
		function db_q($sql, $values = array()) { global $pdo; $q = $pdo->prepare($sql); $q->execute($values); return $q; }
		function db_items($sql) { return db($sql)->fetchAll(PDO::FETCH_ASSOC); }
		function db_item($sql) { return db($sql)->fetch(PDO::FETCH_ASSOC); }
		function db_values($sql) { return db($sql)->fetchAll(PDO::FETCH_COLUMN); }
		function db_value($sql) { return db($sql)->fetchColumn(); }
		function pg_schema_has($table, $column = "") { return $table === "form_fields"; }
		function output_error($text) { throw new Exception($text); }
		function pg_email_one_spelling($address) { return (string) $address; }
		function check_edit_access($folder) { return false; }
		function validate_email_address($address) { return strpos($address, "@") > 0; }
		function test_insert_id() { global $pdo; return $pdo->lastInsertId(); }
		require ' . var_export(__DIR__ . '/helpers/list_rows_load.php', true) . ';
		foreach (array("fn/custom_form", "forms/field_form") as $file) {
			eval("?>" . test_list_rows_source("includes/" . $file . ".php"));
		}
		require $pg_dir . "/includes/fn/custom_form_kind.php";
		require $pg_dir . "/includes/fn/form_option_names.php";
		$answers = array();
		foreach (' . var_export($calls, true) . ' as $call) {
			call_user_func_array($call[0], $call[1]);
			$notes = pg_cf_option_notes();
			$rules = json_decode((string) db_value("SELECT rules FROM form_fields WHERE id = 1"), true);
			$answers[] = array(
				"earlier" => array_column($rules["earlier"] ?? array(), "was", "is"),
				"keys" => $rules["option_keys"] ?? array(),
				"rules" => array_diff_key((array) $rules, array("earlier" => 1, "option_keys" => 1)),
				"notes" => array_column($notes, "text"),
				"warnings" => count(array_filter(array_column($notes, "warning"))),
				"mail" => array_column(db_items("SELECT value, email_address FROM form_field_options WHERE form_field_id = 1 ORDER BY sort_order"), "email_address", "value"),
				"targets" => db_values("SELECT value FROM target_options ORDER BY id"),
				"data" => db_values("SELECT data FROM form_data ORDER BY id"),
			);
		}
		echo json_encode($answers);
	');
}

function test_option_names_each_writer_keeps_and_says()
{
	$design = 'pg_cf_write_field_options';
	$classic = 'pg_field_form_save_options';
	$from = function ($value, $was) {
		return array('value' => $value, 'label' => $value, 'choice' => array('from' => $was === null ? null : array('value' => $was, 'label' => $was), 'was' => '', 'mail' => ''));
	};
	$field = array("page_id = '3'", array('page_id' => 3), 'page_id', 3);
	$lines = function ($text, $were) use ($classic, $field) {
		return array($classic, array(1, 'pick list', $text, $field[0], $field[1], $field[2], $field[3], $were));
	};

	// By the design's elements: the API, MCP, a restored or published page.
	$keyed = _test_option_run('{"option_keys":["sd_1","sd_2"],"required_when":{"field":"x","answers":["y"]}}', array(
		array($design, array(3, 1, 'pick list', _test_option_list(array('Ankara', 'İstanbul'), array('sd_2', 'sd_1')))),
		array($design, array(3, 1, 'pick list', _test_option_list(array('Ankara', 'İstanbul'), array('sd_2', 'sd_1')))),
		array($design, array(3, 1, 'pick list', _test_option_list(array('Ankara', 'Bursa'), array('sd_2', 'sd_8')))),
	));

	if ($keyed === null) {
		return;
	}

	pg_assert_true(!isset($keyed['error']), json_encode($keyed));
	pg_assert_same(array('İstanbul' => array('Istanbul')), $keyed[0]['earlier']);
	pg_assert_same(array('sd_2', 'sd_1'), $keyed[0]['keys']);
	pg_assert_same(array('required_when'), array_keys($keyed[0]['rules']), 'the other rules stay');
	pg_assert_same('ist@example.test', $keyed[0]['mail']['İstanbul'], 'its address follows it too');
	pg_assert_same(array('İstanbul', 'Ankara'), $keyed[0]['targets'], 'another pick list goes on showing it');
	pg_assert_same(array('Istanbul', 'Ankara'), $keyed[0]['data'], 'no stored answer is rewritten');
	pg_assert_same(array(2, 1), array(count($keyed[0]['notes']), $keyed[0]['warnings']), json_encode($keyed[0]['notes'], JSON_UNESCAPED_UNICODE));
	pg_assert_contains('“Your city”: the earlier answers go on counting for the renamed option (“Istanbul” → “İstanbul”)', $keyed[0]['notes'][0]);
	pg_assert_contains('“Istanbul” is still used in the condition of the field “Shore”, a filter of the list on the page “places”. Change it to “İstanbul”', $keyed[0]['notes'][1]);
	pg_assert_same(array($keyed[0]['earlier'], array()), array($keyed[1]['earlier'], $keyed[1]['notes']), 'the same save again changes and says nothing');
	pg_assert_same(array(array(), array()), array($keyed[2]['earlier'], $keyed[2]['notes']), 'one deleted, one added: no rename, and nothing unsure about it');

	// By what the editor read, for a form saved before it had the ids; an
	// editor still open after that names the value of then.
	$told = _test_option_run('', array(
		array($design, array(3, 1, 'pick list', array($from('İstanbul', 'Istanbul'), $from('Ankara', 'Ankara')))),
		array($design, array(3, 1, 'pick list', array($from('Stamboul', 'Istanbul'), $from('Ankara', 'Ankara')))),
		array($design, array(3, 1, 'pick list', array($from('Ankara', 'Stamboul'), $from('Stamboul', 'Ankara')))),
	));
	pg_assert_same(array('İstanbul' => array('Istanbul')), $told[0]['earlier']);
	pg_assert_same(array('Stamboul' => array('İstanbul', 'Istanbul')), $told[1]['earlier']);
	pg_assert_same(array('Ankara' => array('İstanbul', 'Istanbul')), $told[2]['earlier'], 'a swap: what only one had goes with it');
	pg_assert_contains('“Ankara” now belong to the option that has this text', $told[2]['notes'][0]);

	// Edit Field, its lines followed by the browser, and not.
	$panel = _test_option_run('', array(
		$lines("İstanbul\r\nAnkara", '["Istanbul","Ankara"]'),
		$lines("Ankara\r\nBursa", '["Ankara",null]'),
	));
	pg_assert_same(array('İstanbul' => array('Istanbul')), $panel[0]['earlier']);
	pg_assert_same(array(array(), array()), array($panel[1]['earlier'], $panel[1]['notes']));

	// Not "İstanbul": before PHP 7.3 its lower case equals that of "Istanbul",
	// and the two are one option there.
	$blind = _test_option_run('', array($lines("Stamboul\r\nAnkara", '')));
	pg_assert_same(array(), $blind[0]['earlier'], 'no sure pairing: nothing is kept');
	pg_assert_same(1, count($blind[0]['notes']));
	pg_assert_contains('the answers “Istanbul” stay under their own text', $blind[0]['notes'][0]);
	pg_assert_same(1, $blind[0]['warnings']);

	$older = _test_option_run('{"earlier":[{"is":"Ankara","was":["Istanbul"]}]}', array($lines("Istanbul x\r\nBursa", '')));
	pg_assert_contains('the answers “Istanbul”, “Ankara” stay', str_replace('“Ankara”, “Istanbul”', '“Istanbul”, “Ankara”', $older[0]['notes'][0] ?? ''), 'the answers under a value it had before are named too');
}

// The design names each option's element, the inputs of a group and the
// options of a pick list.
function test_option_names_design_gives_each_option_its_element()
{
	$node = function ($tag, $id, $attrs, $children = array(), $text = '') {
		$list = array();
		foreach ($attrs as $name => $value) $list[] = array('name' => $name, 'value' => $value);

		return array('_id' => $id, 'type' => 'semantic', 'props' => array('tag' => $tag, 'text' => $text, '_attrs' => $list), 'children' => $children);
	};
	$fields = _pg_cf_controls($node('div', 'sd_1', array(), array(
		$node('select', 'sd_2', array('name' => 'city'), array($node('option', 'sd_3', array('value' => 'a'), array(), 'A'))),
		$node('input', 'sd_4', array('type' => 'radio', 'name' => 'way', 'value' => 'b')),
	)));
	pg_assert_same(array('sd_3', 'sd_4'), array($fields['city']['options'][0]['key'], $fields['way']['options'][0]['key']));
}

// A draft that only renames a choice, written onto the live page.
function test_option_names_published_draft_writes_the_choices()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/page_copy_parts.php');
	$own = array(array('id' => 5, 'name' => 'city', 'required' => false, 'rules' => array(), 'options' => array(array('value' => 'Istanbul', 'label' => 'Istanbul', 'id' => 1))));
	$drawn = array(array('id' => 0, 'name' => 'City', 'required' => false, 'rules' => array(), 'options' => array(array('value' => 'İstanbul', 'label' => 'İstanbul', 'key' => 'sd_1'))));
	$written = pg_page_copy_form_fields($drawn, $own, false);
	pg_assert_same(array(5, 'İstanbul'), array($written[0]['id'] ?? 0, $written[0]['options'][0]['value'] ?? ''), 'the site refused the new choice before');
	$drawn[0]['options'][0] = array('value' => 'Istanbul', 'label' => 'Istanbul');
	pg_assert_same(array(), pg_page_copy_form_fields($drawn, $own, false), 'the same choices: nothing to write');
}

// ── The readers ───────────────────────────────────────────────────────

function _test_option_renamed_field($type = 'radio button', $more = array())
{
	return $more + array('id' => 4, 'type' => $type, 'rules' => '{"earlier":[{"is":"İstanbul","was":["Istanbul","Stamboul"]},{"is":"2","was":["1"]}]}');
}

function test_option_names_the_summary_counts_one_bar()
{
	$rows = array(array('answer' => 'Istanbul', 'answers' => 5), array('answer' => 'İstanbul', 'answers' => 2), array('answer' => '1', 'answers' => 4), array('answer' => 'Bursa', 'answers' => 1));
	$bars = pg_form_summary_choice(_test_option_list(array('İstanbul', '2')), $rows, 12, null, pg_cf_option_earlier(_test_option_renamed_field()));
	pg_assert_same(array(array('İstanbul', 7, true), array('2', 4, true), array('Bursa', 1, false)), array_map(function ($bar) {
		return array($bar['value'], $bar['count'], $bar['option']);
	}, $bars));

	$merged = pg_form_summary_merge(array(7, 8), array(
		array('id' => 1, 'page_id' => 7, 'name' => 'city', 'type' => 'radio button', 'rules' => ''),
		_test_option_renamed_field('radio button', array('id' => 2, 'page_id' => 8, 'name' => 'City'))));
	pg_assert_same('İstanbul', $merged[0]['earlier']['Istanbul'], 'renamed on the form\'s second page');
}

function test_option_names_the_filter_asks_for_every_value()
{
	$choice = _test_option_renamed_field() + array('options' => _test_option_list(array('İstanbul', '2', 'Ankara')));

	foreach (array('İstanbul', 'stamboul') as $typed) {
		$named = pg_submitted_form_list_named_option($choice, $typed);
		pg_assert_same(array('İstanbul', 'Istanbul', 'Stamboul'), $named['values'], $typed);
		pg_assert_same(array('2', '1', 'Ankara'), $named['others']);
	}
}

function test_option_names_the_quiz_follows()
{
	$score = function ($key, $answer, $type = 'radio button') {
		$field = _test_option_renamed_field($type, array('quiz_question' => 1, 'quiz_answer' => $key));

		return pg_cf_quiz_score(array($field), array(4 => $answer), array(), array(4 => _test_option_list(array('İstanbul', 'Ankara'))));
	};
	pg_assert_same(array(100, 100, 100, 0), array($score('İstanbul', 'Stamboul'), $score('Stamboul', 'İstanbul'), $score('Stamboul', 'Stamboul'), $score('Stamboul', 'Ankara')));
	pg_assert_same(array(100, 0), array($score("Ankara\nStamboul", array('İstanbul', 'Ankara'), 'check box'), $score("Ankara\nStamboul", array('İstanbul'), 'check box')));

	$fields = array(_test_option_renamed_field('radio button', array('name' => 'city')),
		array('id' => 5, 'name' => 'shore', 'type' => 'text box', 'rules' => '{"shown_when":{"field":"city","answers":["İstanbul"]}}'));
	$rows = array(array('form_field_id' => 4, 'data' => 'Istanbul', 'file_id' => 0));
	pg_assert_same(array(), pg_cf_shown_when_hidden($fields, pg_cf_quiz_stored_values($fields, $rows, true)), 'the field was shown to that visitor');
	pg_assert_same(array('4' => 'Istanbul'), pg_cf_quiz_stored_values($fields, $rows), 'as it was given');
}

function test_option_names_the_edit_screen_leaves_the_answer()
{
	$options = _test_option_list(array('İstanbul', 'Ankara'));
	$shown = pg_submitted_form_keep_stored_options($options, 'Istanbul', 4, _test_option_renamed_field());
	pg_assert_same(array(array('Istanbul', 'İstanbul'), array('Ankara', 'Ankara')), array_map(function ($o) { return array($o['value'], $o['label']); }, $shown),
		'the option of today, which sends back what is stored');

	$both = pg_submitted_form_keep_stored_options($options, array('Istanbul', 'İstanbul', 'Bursa'), 4, _test_option_renamed_field('check box'));
	pg_assert_same(array('İstanbul', 'Ankara', 'Istanbul', 'Bursa'), array_column($both, 'value'), 'both stored: each stays');
	pg_assert_contains('(not in the list)', end($both)['label']);
}

function test_option_names_rules_and_flows_that_name_it()
{
	$rules = pg_cf_rules_clean('{"shown_with":[{"field":"City","answers":["Istanbul"]}]}');
	pg_assert_same(array(true, false, false), array(pg_cf_rules_name_answer($rules, 'city', 'Istanbul'), pg_cf_rules_name_answer($rules, 'city', 'İstanbul'), pg_cf_rules_name_answer($rules, 'town', 'Istanbul')));
	$filters = array(array('field' => 'City', 'operator' => 'is equal to', 'value' => 'Istanbul'));
	pg_assert_same(array(true, false, false), array(pg_cf_option_in_rows($filters, 'city', 'Istanbul'), pg_cf_option_in_rows($filters, 'city', 'is'), pg_cf_option_in_rows($filters, 'town', 'Istanbul')));
	$graph = array('nodes' => array(array('config' => array('page_id' => 3)), array('config' => array('left' => '{{n1.form_answer_4}}', 'value' => 'Istanbul'))));
	pg_assert_same(array(true, true, false, false), array(pg_cf_option_in_graph($graph, 3, 9, 'Istanbul'), pg_cf_option_in_graph($graph, 8, 4, 'Istanbul'),
		pg_cf_option_in_graph($graph, 8, 9, 'Istanbul'), pg_cf_option_in_graph($graph, 3, 4, 'Ankara')));
}

// Every query that finds a choice's e-mail address by the stored answer.
function test_option_names_mails_follow_the_choice()
{
	foreach (array('add_comment.php' => 1, 'custom_form.php' => 1, 'get_page_content.php' => 1, 'includes/fn/form_mails.php' => 1, 'includes/fn/mail.php' => 2, 'includes/fn/widgets_comments.php' => 1) as $file => $times) {
		$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);
		pg_assert_same($times, substr_count($source, 'pg_cf_option_answer_sql('), $file);
		pg_assert_same(0, preg_match('/form_data\.data = form_field_options\.value|form_field_options\.value = form_data\.data/', $source), $file);
	}

	// The condition itself over SQLite, whose NOCASE stands for a collation
	// to which two options are one text.
	$found = pg_test_php_run('
		if (!class_exists("PDO") || !in_array("sqlite", PDO::getAvailableDrivers(), true)) { echo "null"; exit; }
		define("PG_FUNCTIONS_DIR", $pg_dir);
		$pdo = new PDO("sqlite::memory:");
		$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
		$pdo->exec("CREATE TABLE form_field_options (form_field_id INT, value TEXT COLLATE NOCASE, email_address TEXT)");
		$pdo->exec("CREATE TABLE form_data (form_field_id INT, data TEXT COLLATE NOCASE)");
		$pdo->exec("INSERT INTO form_field_options VALUES (4, \'small\', \'a\'), (4, \'Small\', \'b\'), (4, \'Large\', \'c\'), (4, \'NEW\', \'d\')");
		function e($text) { return str_replace("\'", "\'\'", $text); }
		function pg_schema_has($table, $column) { return true; }
		function pg_cf_type_has_options($type) { return true; }
		function db_items($sql) { return array(array("id" => 4, "type" => "pick list", "rules" => json_encode(array("earlier" => array(array("is" => "Large", "was" => array("new"))))))); }
		require $pg_dir . "/includes/fn/form_option_names.php";
		$sql = pg_cf_option_answer_sql(3);
		$out = array(strpos($sql, "?"));
		foreach (array("small", "Small", "SMALL", "Large", "LARGE", "new", "NEW") as $answer) {
			$pdo->exec("DELETE FROM form_data");
			$pdo->prepare("INSERT INTO form_data VALUES (4, ?)")->execute(array($answer));
			$out[$answer] = implode("", $pdo->query(str_replace("AS BINARY)", "AS BLOB)", "SELECT email_address FROM form_field_options JOIN form_data ON form_data.form_field_id = form_field_options.form_field_id WHERE " . $sql . " ORDER BY email_address"))->fetchAll(PDO::FETCH_COLUMN));
		}
		echo json_encode($out);
	');

	if ($found !== null) {
		pg_assert_same(array(0 => false, 'small' => 'a', 'Small' => 'b', 'SMALL' => 'ab', 'Large' => 'c', 'LARGE' => 'c', 'new' => 'c', 'NEW' => 'd'), $found,
			'each to its own option; one no option has exactly is matched as before');
	}

	$site = (string) file_get_contents(PG_FUNCTIONS_DIR . '/custom_form.php');
	pg_assert_same(3, substr_count($site, 'value AS BINARY) = CAST('), 'the addresses and the upload folder of the choice sent');
}

// ── Two options that differ by a letter's case or accent ──────────────

// What a case fold joins differs between PHP versions ("İ" is "i" before
// 7.3), so the texts are compared as written and the answer is the same on
// every version.
function test_option_names_two_spellings_are_two_options()
{
	$pairs = array('dotted I' => array('Istanbul', 'İstanbul'), 'dotless i' => array('IRMAK', 'ırmak'), 'case' => array('small', 'Small'), 'sharp s' => array('Straße', 'STRASSE'),
		'sigma' => array("\u{039F}\u{03A3}", "\u{03BF}\u{03C2}"), 'two ways to write é' => array("caf\u{00E9}", "cafe\u{0301}"));

	foreach ($pairs as $name => $pair) {
		list($a, $b) = $pair;

		pg_assert_same(array(), pg_cf_kept_choices(_test_option_list(array($a)), _test_option_list(array($b))), $name . ': one gone, one new');
		pg_assert_same(array(1 => 1), pg_cf_kept_choices(_test_option_list(array($a, 'x')), _test_option_list(array($b, 'x'))), $name . ': beside another option');

		// Both in one field, the first renamed.
		$keys = array('sd_1', 'sd_2');
		$plan = _test_option_plan(array($a, $b), array('Other town', $b), $keys, $keys);
		pg_assert_same(array(array('Other town' => array($a)), array()), array($plan['earlier'], $plan['moved']), $name);
		$field = array('type' => 'radio button', 'rules' => json_encode(array('earlier' => array(array('is' => 'Other town', 'was' => array($a))))));
		$bars = pg_form_summary_choice(_test_option_list(array('Other town', $b)), array(array('answer' => $a, 'answers' => 5), array('answer' => $b, 'answers' => 2)), 7, null, pg_cf_option_earlier($field));
		pg_assert_same(array('Other town' => 5, $b => 2), array_column($bars, 'count', 'value'), $name . ': each its own answers');

		$named = pg_submitted_form_list_named_option($field + array('options' => _test_option_list(array('Other town', $b))), $b);
		pg_assert_same(array(array($b), true), array($named['values'], in_array($a, $named['others'], true)), $name . ': the filter leaves the other\'s out');

		// Respelled on purpose, by the option's own key.
		$own = _test_option_plan(array($a, 'x'), array($b, 'x'), $keys, $keys);
		pg_assert_same(array(array($b => array($a)), array($a => $b)), array($own['earlier'], $own['renamed']), $name . ': the same option under another spelling');
	}
}
