<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A Site Settings pane left open: a save writes the fields changed on it and
 * leaves the others as they are stored by then, so a setting another tab,
 * another person or the software itself changed meanwhile is not put back.
 * pgSettingsKeepOthers() in backend.src.js decides, field by field; it is run
 * under Node, skipped where Node cannot run.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/source_reader.php');

// A query string as the list serializeArray() gives.
function settings_left_open_test_fields($text)
{
	$fields = array();

	foreach (($text === '') ? array() : explode('&', $text) as $pair) {
		list($name, $value) = explode('=', $pair, 2);
		$fields[] = array('name' => $name, 'value' => $value);
	}

	return $fields;
}

// One case: what the pane was drawn with, what its form held then, what it
// holds now, what it would be drawn with now, and the names of controls that
// post nothing (a box that is off). Answers what is posted, as a query
// string; false when Node cannot run.
function settings_left_open_test_run($drawn, $held, $now, $fresh, $off = array(), $off_fresh = null)
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/backend.src.js');

	pg_assert_true(preg_match('/^window\.pgSettingsKeepOthers = function \(.*?^\};$/ms', $source, $m) === 1, 'backend.src.js defines window.pgSettingsKeepOthers');

	$out = array();
	$code = 1;

	if (function_exists('exec')) {
		@exec('node --version 2>&1', $out, $code);
	}

	$file = ($code === 0) ? @tempnam(sys_get_temp_dir(), 'pgopen') : false;

	if ($file === false) {
		return false;
	}

	$side = function ($text, $off) {
		$fields = settings_left_open_test_fields($text);

		return array('fields' => $fields, 'names' => array_values(array_unique(array_merge(array_column($fields, 'name'), $off))));
	};

	file_put_contents($file, "var window = {};\n" . ($m[0] ?? '') . "\nconsole.log(window.pgSettingsKeepOthers.apply(null, " . json_encode(array(
		$side($drawn, $off), settings_left_open_test_fields($held), settings_left_open_test_fields($now), $side($fresh, ($off_fresh === null) ? $off : $off_fresh),
	)) . ").map(function (f) { return f.name + '=' + f.value; }).join('&'));");

	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);

	pg_assert_same(0, $code, 'the Node script runs: ' . implode("\n", array_slice($out, 0, 8)));

	return implode("\n", $out);
}

function settings_left_open_test_same($expected, $actual, $what)
{
	if ($actual !== false) {
		pg_assert_same($expected, $actual, $what);
	}
}

function test_settings_left_open_keeps_what_others_changed()
{
	settings_left_open_test_same('keep=44&days=77', settings_left_open_test_run('keep=30&days=90', 'keep=30&days=90', 'keep=30&days=77', 'keep=44&days=90'),
		'the number another person changed is kept, the one changed here is written');

	settings_left_open_test_same('keep=50', settings_left_open_test_run('keep=30', 'keep=30', 'keep=50', 'keep=44'),
		'a field changed on both sides takes the one saved last');

	settings_left_open_test_same('a=1&b=2', settings_left_open_test_run('a=1&b=1', 'a=1&b=1', 'a=1&b=2', 'a=1&b=1'),
		'nothing changed meanwhile: the form is posted as it is');
}

function test_settings_left_open_switches()
{
	settings_left_open_test_same('phone=5', settings_left_open_test_run('maintenance=1&phone=1', 'maintenance=1&phone=1', 'maintenance=1&phone=5', 'phone=1', array(), array('maintenance')),
		'a switch turned off meanwhile is not turned on again');

	settings_left_open_test_same('phone=5&waf=1', settings_left_open_test_run('phone=1', 'phone=1', 'phone=5', 'waf=1&phone=1', array('waf')),
		'a switch turned on meanwhile is not turned off again');

	settings_left_open_test_same('', settings_left_open_test_run('waf=1', 'waf=1', '', 'waf=1', array(), array('waf')),
		'a switch turned off here goes off');
}

function test_settings_left_open_own_spelling_and_lists()
{
	settings_left_open_test_same('limit=9000&x=2', settings_left_open_test_run('limit=2400&x=1', 'limit=2.400&x=1', 'limit=2.400&x=2', 'limit=9000&x=1'),
		'a figure the page masks is untouched when it stands as the page spelled it');

	settings_left_open_test_same('limit=2.400&x=2', settings_left_open_test_run('limit=2400&x=1', 'limit=2.400&x=1', 'limit=2.400&x=2', 'limit=2400&x=1'),
		'a figure nobody changed goes as the page spells it');

	settings_left_open_test_same('d[]=1&d[]=2&d[]=3&x=2', settings_left_open_test_run('d[]=1&x=1', 'd[]=1&x=1', 'd[]=1&x=2', 'd[]=1&d[]=2&d[]=3&x=1'),
		'a list of choices is one value');

	settings_left_open_test_same('r[1][from][]=9&r[1][to][]=5&x=1', settings_left_open_test_run('r[1][from][]=1&r[1][to][]=5&x=1', 'r[1][from][]=1&r[1][to][]=5&x=1', 'r[1][from][]=9&r[1][to][]=5&x=1', 'r[1][from][]=1&r[1][from][]=2&r[1][to][]=5&r[1][to][]=6&x=1'),
		'the columns of a record\'s rows go together, so no row gets another\'s end');
}

function test_settings_left_open_marks_and_records()
{
	settings_left_open_test_same('n=1002&n_was=1001', settings_left_open_test_run('n=1001&n_was=1001', 'n=1001&n_was=1001', 'n=1002&n_was=1001', 'n=1005&n_was=1005'),
		'the mark of what a changed field was stays, so its own check still sees the clash');

	settings_left_open_test_same('n=1005&n_was=1005&x=2', settings_left_open_test_run('n=1001&n_was=1001&x=1', 'n=1001&n_was=1001&x=1', 'n=1001&n_was=1001&x=2', 'n=1005&n_was=1005&x=1'),
		'the mark follows its untouched field');

	settings_left_open_test_same('x=2&s[7][name]=New', settings_left_open_test_run('x=1', 'x=1', 'x=2', 'x=1&s[7][name]=New'),
		'a record added meanwhile is posted as it is stored');

	settings_left_open_test_same('s[new][order]=4&s[new][name]=Yoga&x=1', settings_left_open_test_run('s[new][order]=4&s[new][name]=&x=1', 's[new][order]=4&s[new][name]=&x=1', 's[new][order]=4&s[new][name]=Yoga&x=1', 's[new][order]=5&s[new][name]=&x=1'),
		'the fields of an add form that was filled in go together, so one sent again is the same record');

	settings_left_open_test_same('s[new][order]=5&s[new][name]=&x=2', settings_left_open_test_run('s[new][order]=4&s[new][name]=&x=1', 's[new][order]=4&s[new][name]=&x=1', 's[new][order]=4&s[new][name]=&x=2', 's[new][order]=5&s[new][name]=&x=1'),
		'an add form left empty follows the pane');

	settings_left_open_test_same('x=2&s[7][name]=Old', settings_left_open_test_run('x=1&s[7][name]=Old', 'x=1&s[7][name]=Old', 'x=2&s[7][name]=Old', 'x=1'),
		'a field the pane no longer draws goes as it was');

	settings_left_open_test_same('pg_settings_release=1&x=2', settings_left_open_test_run('pg_settings_release=1&x=1', 'pg_settings_release=1&x=1', 'pg_settings_release=1&x=2', 'pg_settings_release=2&x=9'),
		'a pane drawn before an update is posted as it is, for the save to refuse');
}

function test_settings_left_open_a_records_mark()
{
	settings_left_open_test_same('a[5][name]=Mine&a[5][note]=Theirs&a_was[5]=old&a[50][name]=B&a_was[50]=new50', settings_left_open_test_run(
		'a[5][name]=A&a[5][note]=N&a_was[5]=old&a[50][name]=B&a_was[50]=old50', 'a[5][name]=A&a[5][note]=N&a_was[5]=old&a[50][name]=B&a_was[50]=old50',
		'a[5][name]=Mine&a[5][note]=N&a_was[5]=old&a[50][name]=B&a_was[50]=old50', 'a[5][name]=Theirs too&a[5][note]=Theirs&a_was[5]=new&a[50][name]=B&a_was[50]=new50'),
		'the mark of a record one field of which was changed stays, so its check still sees the clash; an untouched record\'s follows it');

	settings_left_open_test_same('p[k][g]=3&p_was[k][g]=1&p[k][h]=9&p_was[k][h]=9', settings_left_open_test_run(
		'p[k][g]=1&p_was[k][g]=1&p[k][h]=1&p_was[k][h]=1', 'p[k][g]=1&p_was[k][g]=1&p[k][h]=1&p_was[k][h]=1', 'p[k][g]=3&p_was[k][g]=1&p[k][h]=1&p_was[k][h]=1', 'p[k][g]=2&p_was[k][g]=2&p[k][h]=9&p_was[k][h]=9'),
		'a mark of one field of a record goes with that field');
}

function test_settings_left_open_the_dialog_asks_before_it_posts()
{
	$script = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/backend.src.js');

	pg_assert_same(1, preg_match('/^    function send\(button\) \{.*?^    \}$/ms', $script, $m));
	pg_assert_contains('again: 1', $m[0] ?? '');
	pg_assert_contains('pgSettingsKeepOthers(', $m[0] ?? '');

	// A drawer's fields name the form they belong to: in a form without that id
	// they belong to none, and what somebody else saved there is written over.
	pg_assert_same(1, preg_match('/^    function drawnFields\(answer\) \{.*?^    \}$/ms', $script, $m));
	pg_assert_contains('box.id = form.id;', $m[0] ?? '');

	$pane = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/settings_pane.php');

	pg_assert_contains("isset(\$_GET['again'])", $pane, 'the pane is read again without handing anything over');
}
