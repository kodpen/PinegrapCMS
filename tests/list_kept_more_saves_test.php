<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A save of the contacts' choice for a group's e-mail, of a page's style in a
 * previewed theme, of the styles a theme keeps, of a theme module's
 * properties, of a checklist's ticks, of a vote, of an answer of several
 * choices, of a link that waits to be opened or of a translated content's
 * places keeps what was there when the database refuses a row, and writes the
 * same rows as before when it does not.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// Runs $script, which echoes the test_kept() of a refused new row and the one
// of a refused changed row (null where no stored row is changed).
function _test_more_saves($script, $saved, $what, $said = 'Query failed.')
{
	$answer = pg_test_php_run('define("PG_FUNCTIONS_DIR", $pg_dir); require ' . var_export(__DIR__ . '/helpers/list_half_world.php', true) . ";\n" . <<<'PHP'
// A stored row the database refuses to change.
function test_kept_change($table, $start, $save, $read)
{
	global $pdo;
	$start();
	$out = array('start' => $read(), 'said' => '');
	$pdo->exec("CREATE TRIGGER sbx_change BEFORE UPDATE ON $table BEGIN SELECT RAISE(ABORT, 'refused'); END");
	try { $said = $save(); $out['said'] = is_scalar($said) ? var_export($said, true) : ''; } catch (RuntimeException $error) { $out['said'] = $error->getMessage(); }
	$pdo->exec('DROP TRIGGER sbx_change');
	$out['refused'] = $read();
	return $out;
}
PHP
		. "\n" . $script);

	if ($answer === null) {
		return;
	}

	pg_assert_same($saved, $answer[0]['saved'] ?? $answer, $what . ': a save that goes through');

	foreach (array('a refused new row', 'a refused change') as $index => $case) {
		if ($answer[$index] ?? null) {
			pg_assert_same($answer[$index]['start'], $answer[$index]['refused'], $what . ': ' . $case . ' leaves what there was');
			pg_assert_same($said, $answer[$index]['said'], $what . ': the save says it, ' . $case);
		}
	}
}

function test_more_saves_opt_in_answers()
{
	_test_more_saves(<<<'PHP'
eval(test_function('includes/fn/contacts.php', 'pg_contact_group_opt_in_write'));
$start = test_tables(array('opt_in' => 'contact_id INT, contact_group_id INT, opt_in INT'),
	array('opt_in' => array(array(1, 5, 1), array(2, 5, 0), array(2, 5, 1), array(1, 6, 1), array(9, 5, 1))));
$save = function () { return pg_contact_group_opt_in_write(5, array(1, 2, 3, 4, 3), 0); };
$read = test_lines('opt_in', 'contact_group_id, contact_id, opt_in');
echo json_encode(array(test_kept('opt_in', 0, $start, $save, $read), test_kept_change('opt_in', $start, $save, $read)));
PHP
	, array('5 1 0', '5 2 0', '5 3 0', '5 4 0', '5 9 1', '6 1 1'), 'the choice for a group', 'false');
}

function test_more_saves_one_row_of_a_table_without_row_id()
{
	_test_more_saves(<<<'PHP'
$start = test_tables(array('preview_styles' => 'page_id INT, theme_id INT, style_id INT, device_type TEXT'),
	array('preview_styles' => array(array(1, 7, 3, 'desktop'), array(1, 7, 4, 'desktop'), array(1, 7, 5, 'mobile'), array(2, 7, 6, 'desktop'))));
$put = function ($page, $row) { return pg_list_row_replace('preview_styles', array('page_id' => $page, 'theme_id' => 7, 'device_type' => 'desktop'), $row) or output_error('Query failed.'); };
$save = function () use ($put) { $put(3, array('style_id' => 9)); $put(1, array('style_id' => 8)); $put(2, null); };
$read = test_lines('preview_styles', 'page_id, device_type, style_id');
$new = test_kept('preview_styles', 0, $start, $save, $read);
$change = test_kept_change('preview_styles', $start, function () use ($put) { $put(1, array('style_id' => 8)); }, $read);
echo json_encode(array($new, $change));
PHP
	, array('1 desktop 8', '1 mobile 5', '3 desktop 9'), 'the style of a page');
}

function test_more_saves_styles_a_theme_keeps()
{
	_test_more_saves(<<<'PHP'
eval(test_function('includes/forms/theme_file_form.php', 'pg_theme_keep_page_styles'));
$start = test_tables(array('page' => 'page_id INT, page_style INT, mobile_style_id INT', 'preview_styles' => 'page_id INT, theme_id INT, style_id INT, device_type TEXT'),
	array('page' => array(array(1, 11, 0), array(2, 12, 22), array(3, 0, 23), array(4, null, 0), array(5, 15, 0)),
		'preview_styles' => array(array(1, 7, 3, 'desktop'), array(3, 7, 4, 'desktop'), array(8, 7, 4, 'desktop'), array(2, 7, 12, 'desktop'), array(1, 7, 5, 'mobile'), array(1, 6, 6, 'desktop'))));
$save = function () { pg_theme_keep_page_styles(7, 'desktop'); };
$read = test_lines('preview_styles', 'theme_id, device_type, page_id, style_id');
$new = test_kept('preview_styles', 0, $start, $save, $read);
echo json_encode(array($new));
PHP
	, array('6 desktop 1 6', '7 desktop 1 11', '7 desktop 2 12', '7 desktop 5 15', '7 mobile 1 5'), 'the styles a theme keeps');
}

function test_more_saves_theme_module_properties()
{
	_test_more_saves(<<<'PHP'
$start = test_tables(array('system_theme_css_rules' => "id INTEGER PRIMARY KEY AUTOINCREMENT, file_id INT, area TEXT DEFAULT '', `row` INT DEFAULT 0, col INT DEFAULT 0, module TEXT DEFAULT '', region_type TEXT DEFAULT '', region_name TEXT DEFAULT '', property TEXT, value TEXT"),
	array('system_theme_css_rules' => array(
		array(1, 5, 'site_top', 1, 2, 'text', '', '', 'color', 'red'), array(2, 5, 'site_top', 1, 2, 'text', '', '', 'size', '1'), array(3, 5, 'site_top', 1, 3, 'text', '', '', 'color', 'blue'),
		array(4, 5, 'ad_region', 0, 0, '', 'ad', 'one', 'color', 'red'), array(5, 5, 'ad_region', 0, 0, '', 'ad', 'two', 'color', 'red'), array(6, 5, 'menu_region', 0, 0, '', 'menu', 'one', 'color', 'red'), array(7, 6, 'site_top', 1, 2, 'text', '', '', 'color', 'red'))));
$text = test_block('theme_designer.php', '// loop through the css properties in order to add them to the database', '// get filename from the database');
$save = function () use ($text) {
	$id = 5;
	$_SESSION['software']['theme_designer'][5]['preview_properties'] = array(
		'site_top' => array('r1c2' => array('text' => array('size' => '2', 'color' => "O'x", 'none' => ''))),
		'ad_region' => array('one' => array('base_module' => array('color' => 'green'))),
		'menu_region' => array('one' => array('base_module' => '')));
	eval($text);
};
$read = test_lines('system_theme_css_rules', 'file_id, area, `row`, col, module, region_type, region_name, property, value');
$out = test_kept('system_theme_css_rules', 1, $start, $save, $read);
echo json_encode(array($out));
PHP
	, array('5 ad_region 0 0  ad one color green', '5 ad_region 0 0  ad two color red', "5 site_top 1 2 text   color O'x", '5 site_top 1 2 text   size 2', '5 site_top 1 3 text   color blue', '6 site_top 1 2 text   color red'), 'the properties of a theme');
}

function test_more_saves_checklist_ticks()
{
	_test_more_saves(<<<'PHP'
function ws_checks_remap_rows($rows, $old, $new) {
	$out = array();
	foreach ($rows as $row) { if (isset($new[$row['item']])) { $out[] = array('item' => $new[$row['item']]) + $row; } }
	return $out;
}
eval(test_function('includes/workspace/interact.php', 'ws_checks_remap_in'));
$start = test_tables(array('ws_checks' => 'message_id INT, item INT, checked INT, user_id INT, updated_at INT, guest_id INT, app_id INT, PRIMARY KEY (message_id, item)'),
	array('ws_checks' => array(array(3, 0, 1, 7, 50, 0, 0), array(3, 1, 0, 8, 51, 4, 0), array(3, 2, 1, 0, 52, 0, 6), array(4, 0, 1, 7, 50, 0, 0))));
$save = function ($new) { return function () use ($new) { ws_checks_remap_in('ws_checks', 'message_id', 3, '', $new); }; };
$read = test_lines('ws_checks', 'message_id, item, checked, user_id, updated_at, guest_id, app_id');
$out = test_kept('ws_checks', 0, $start, $save(array(0 => 1, 1 => 5)), $read);
echo json_encode(array($out));
PHP
	, array('3 1 1 7 50 0 0', '3 5 0 8 51 4 0', '4 0 1 7 50 0 0'), 'the ticks of a checklist');
}

function test_more_saves_a_vote()
{
	_test_more_saves(<<<'PHP'
function ws_poll_vote_late($poll, $time) { return ''; }
$text = test_block('includes/workspace/poll_vote_write.php', "\$worded = pg_schema_has(", "\n    }");
$start = test_tables(array('ws_poll_votes' => "poll_id INT, option_id INT, user_id INT, guest_id INT DEFAULT 0, app_id INT DEFAULT 0, created_at INT, other_text TEXT DEFAULT '', PRIMARY KEY (poll_id, option_id, user_id, guest_id, app_id)"),
	array('ws_poll_votes' => array(array(1, 11, 7, 0, 0, 50, ''), array(1, 13, 7, 0, 0, 50, 'old'), array(1, 11, 8, 0, 0, 50, ''), array(1, 11, 7, 4, 0, 50, ''), array(2, 11, 7, 0, 0, 50, ''))));
$save = function () use ($text) {
	$poll_id = 1; $user_id = 7; $guest = $ready = true; $guest_id = $app_id = 0; $chosen = array(12, 13); $other_id = 13; $time = 60; $words = "O'x";
	eval(str_replace('$text', '$words', str_replace('$words', '$said', $text)));
};
$read = test_lines('ws_poll_votes', 'poll_id, option_id, user_id, guest_id, app_id, created_at, other_text');
echo json_encode(array(test_kept('ws_poll_votes', 0, $start, $save, $read)));
PHP
	, array('1 11 7 4 0 50 ', '1 11 8 0 0 50 ', '1 12 7 0 0 60 ', "1 13 7 0 0 60 O'x", '2 11 7 0 0 50 '), 'a vote');
}

function test_more_saves_several_choices_of_a_record()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/changes.php');
	pg_assert_contains("pg_form_answer_replace(\$id, \$field['id'], array_map(function (\$line)", $source);
	pg_assert_false(strpos($source, 'DELETE FROM form_data WHERE form_id = \'" . $id . "\' AND form_field_id'), 'the stored answer is not deleted first');
}

function test_more_saves_waiting_links()
{
	_test_more_saves(<<<'PHP'
function test_affected() { global $changed; return $changed; }
$text = test_function('includes/fn/link_request.php', 'pg_link_request_keep');
eval(str_replace(array('mysqli_affected_rows(db::$con)', 'db_q('), array('test_affected()', 'test_ignoring('), $text));
function test_ignoring($sql, $values) {
	global $changed;
	try { $done = db_q(str_replace('UPDATE IGNORE', 'UPDATE OR IGNORE', $sql), $values); } catch (PDOException $met) { $done = false; }
	$changed = $done ? $done->rowCount() : -1;
	return $done;
}
$start = test_tables(array('membership_activations' => 'id INTEGER PRIMARY KEY AUTOINCREMENT, contact_id INT UNIQUE, user_id INT, email TEXT, token_hash TEXT UNIQUE'),
	array('membership_activations' => array(array(1, 5, 0, 'a', 't1'), array(2, 6, 9, 'b', 't2'), array(3, 7, 0, 'c', 't3'))));
$keep = function ($contact, $token) { return pg_link_request_keep('membership_activations', '(contact_id = ?) AND (user_id = 0)', array($contact), array('contact_id' => $contact, 'user_id' => 0, 'email' => "O'x", 'token_hash' => $token)); };
$read = test_lines('membership_activations', 'contact_id, user_id, email, token_hash');
$new = test_kept('membership_activations', 0, $start, function () use ($keep) { return $keep(8, 'n8'); }, $read);
$change = test_kept_change('membership_activations', $start, function () use ($keep) { return $keep(5, 'n5'); }, $read);
$start();
$answers = array($keep(5, 'n5'), $keep(6, 'n6'), $keep(7, 'n5'), $keep(8, 'n8'));
$new['saved'] = array_merge(array_map(function ($answer) { return var_export($answer, true); }, $answers), $read());
echo json_encode(array($new, $change));
PHP
	, array('true', 'false', 'false', 'true', "5 0 O'x n5", '6 9 b t2', '7 0 c t3', "8 0 O'x n8"), 'a link that waits', 'false');
}

function test_more_saves_places_of_translated_texts()
{
	_test_more_saves(<<<'PHP'
eval(test_function('includes/translate/store.php', 'pg_tr_uses_replace'));
$start = test_tables(array('translation_uses' => 'id INTEGER PRIMARY KEY AUTOINCREMENT, string_id INT, owner_type TEXT, owner_id INT, node_id TEXT, field TEXT, position INT, prev_string_id INT, seen_at INT'),
	array('translation_uses' => array(array(1, 1, 'page', 5, 'a', 'text', 0, 0, 1), array(2, 2, 'page', 5, 'b', 'text', 1, 0, 1), array(3, 3, 'page', 6, 'a', 'text', 0, 0, 1))));
$save = function () {
	$values = array();
	for ($i = 10; $i < 211; $i++) { $values[] = "('$i', 'page', '5', 'n', 'text', '$i', '0', '2')"; }
	pg_tr_uses_replace("owner_type = 'page' AND owner_id = '5'", $values);
};
$read = function () { return db_values("SELECT owner_id || ' ' || COUNT(*) || ' ' || MIN(string_id) FROM translation_uses GROUP BY owner_id ORDER BY owner_id"); };
echo json_encode(array(test_kept('translation_uses', 200, $start, $save, $read)));
PHP
	, array('5 201 10', '6 1 3'), 'the places of translated texts');
}
