<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what a second try of the Site keeper may change in a refused
 * article (includes/workspace/site_keeper_second_try_guard.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_API_PANEL')) {
	define('PG_API_PANEL', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_second.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_second_try_guard.php');

function site_keeper_second_try_guard_test_body($more = '')
{
	return '<h2>The table</h2><p>The oak table weighs 1.990 g. It was made in 1990. It also folds, and it is <a href="/oak" title="Oak">sold here</a>.</p>'
		. '<p><img src="/a.jpg" alt="A table"></p><ul><li>Four legs</li><li>Oiled &amp; sanded</li></ul>' . $more;
}

function test_site_keeper_second_try_guard_named_sentences_go()
{
	$was = site_keeper_second_try_guard_test_body();
	$named = array('It was made in 1990.');

	foreach (array(
		'gone' => array('It was made in 1990. ', ''),
		'a part of it' => array('It was made in 1990.', 'It was made.'),
	) as $name => $edit) {
		$is = str_replace($edit[0], $edit[1], $was, $count);
		pg_assert_same(1, $count, $name);
		pg_assert_same(true, ws_keeper_try_only_out($was, $is, $named), $name);
	}

	pg_assert_same(true, ws_keeper_try_only_out('<p>A stands. It is new. It folds.</p>', '<p>A stands. It folds.</p>', array('It is new')), 'without its last sign');
	pg_assert_same(true, ws_keeper_try_only_out('<p>A stands.</p><p>It is new.</p><p>It folds.</p>', '<p>A stands.</p><p>It folds.</p>', array('It is new.')), 'a paragraph with its only sentence');
	pg_assert_same(true, ws_keeper_try_only_out('<ul><li>New.</li></ul><p>It folds.</p>', '<p>It folds.</p>', array('New')), 'a list with its only line');
	pg_assert_same(true, ws_keeper_try_only_out('<p>It is new. It folds.</p><p>It is new.</p>', '<p>It folds.</p>', array('It is new.')), 'everywhere it stands');
	pg_assert_same(true, ws_keeper_try_only_out('<p>The table, <b>made in 1990</b>, folds.</p>', '<p>The table folds.</p>', array('The table, made in 1990, folds.')));
	pg_assert_same(true, ws_keeper_try_only_out("One stands.\nIt is new.\nIt folds.", "One stands.\nIt folds.", array('It is new.')), 'a text without tags');
	pg_assert_same(true, ws_keeper_try_only_out('Yeni bir masa. Türkiye’de üretildi. İyi durur.', 'Yeni bir masa. İyi durur.', array("Türkiye'de üretildi.")), 'the other apostrophe');
	pg_assert_same(true, ws_keeper_try_only_out('<p>One.<br>It is new.<br>Two.</p>', '<p>One.<br>Two.</p>', array('It is new.')));
}

function test_site_keeper_second_try_guard_anything_else_is_held()
{
	$was = site_keeper_second_try_guard_test_body();
	$named = array('It was made in 1990.');

	foreach (array(
		'nothing taken out' => array('', ''),
		'a sentence added' => array('It was made in 1990.', 'It was made in Spain.'),
		'a word added to what stays of it' => array('It was made in 1990.', 'It was made well.'),
		'more than before' => array('It was made in 1990.', 'It was made in 1990 in Spain.'),
		'another sentence changed' => array('1.990 g. It was made in 1990.', '1.900 g.'),
		'another sentence gone' => array('The oak table weighs 1.990 g. It was made in 1990.', ''),
		'a link' => array('It was made in 1990. It also folds, and it is <a href="/oak"', 'It also folds, and it is <a href="/elm"'),
		'a link title' => array('It was made in 1990. It also folds, and it is <a href="/oak" title="Oak"', 'It also folds, and it is <a href="/oak" title="Elm"'),
		'a word after it' => array('It was made in 1990. It also folds', 'It also bends'),
		'a sentence joined to another' => array(' It was made in 1990.', ' Also.'),
	) as $name => $edit) {
		$is = ($edit[0] === '') ? $was : str_replace($edit[0], $edit[1], $was, $count);
		pg_assert_same(($edit[0] === '') ? null : 1, $count ?? null, $name);
		pg_assert_same(false, ws_keeper_try_only_out($was, $is, $named), $name);
		unset($count);
	}

	$out = str_replace('It was made in 1990. ', '', $was);
	pg_assert_same(true, ws_keeper_try_only_out($was, $out, $named));

	foreach (array(
		'a picture\'s text' => array('alt="A table"', 'alt="An oak table of 1990"'),
		'a picture' => array('/a.jpg', '/b.jpg'),
		'no picture' => array('<img src="/a.jpg" alt="A table">', ''),
		'a heading' => array('The table<', 'The 1990 table<'),
		'a list line' => array('<li>Four legs</li>', ''),
		'one more' => array('<li>Four legs</li>', '<li>Four legs</li><li>New</li>'),
		'moved' => array('<li>Four legs</li><li>Oiled &amp; sanded</li>', '<li>Oiled &amp; sanded</li><li>Four legs</li>'),
		'a sign made a tag' => array('&amp; sanded', '& sanded'),
		'a comment' => array('<ul>', '<!-- approved --><ul>'),
		'a tag' => array('<ul>', '<ul class="x">'),
		'a script' => array('<ul>', '<script src="//x"></script><ul>'),
		'inside a sentence' => array('table weighs', 'table <b>weighs</b>'),
		'a hidden attribute' => array('<p>The oak', '<p data-x="It is new">The oak'),
	) as $name => $edit) {
		pg_assert_same(false, ws_keeper_try_only_out($was, str_replace($edit[0], $edit[1], $out), $named), $name);
	}

	pg_assert_same(false, ws_keeper_try_only_out('<p>It costs 10 000 euro.</p>', '<p>It costs 000 euro.</p>', array('It costs 10 000 euro.')), 'a number cut in two');
	pg_assert_same(false, ws_keeper_try_only_out('<p>It costs 10 000 euro.</p>', '<p>It costs 10 euro.</p>', array('It costs 10 000 euro.')));
	pg_assert_same(false, ws_keeper_try_only_out('<p>It folds here and there.</p>', '<p>folds and there.</p>', array('It folds here and there.')), 'two parts out');
	pg_assert_same(false, ws_keeper_try_only_out('<p>It is <a href="/x">new and good</a> now.</p>', '<p>It is <a href="/x">new now.</p>', array('It is new and good now.')), 'half a tag');
	pg_assert_same(false, ws_keeper_try_only_out('<p>It is new.</p><p>&lt;b&gt;A&lt;/b&gt; stays.</p>', '<p><b>A</b> stays.</p>', array('It is new.')), 'a sign that became a tag');

	foreach (array('Not all of it folds.' => 'All of it folds.', 'It also folds.' => 'Also folds.', 'If wet, do not use it.' => 'Do not use it.', 'It folds.' => 'it folds.') as $next => $is) {
		pg_assert_same(false, ws_keeper_try_only_out('<p>It is new. ' . $next . '</p>', '<p>' . $is . '</p>', array('It is new.')), $next);
	}

	foreach (array('It is not safe.' => 'It is safe.', "It doesn't fold, it stands." => 'It fold, it stands.', 'Masa sağlam değil.' => 'Masa sağlam.', 'Es ist nicht sicher.' => 'Es ist sicher.') as $named => $is) {
		pg_assert_same(false, ws_keeper_try_only_out('<p>' . $named . '</p>', '<p>' . $is . '</p>', array($named)), $named);
	}
}

function test_site_keeper_second_try_guard_finds_what_was_named()
{
	$roles = array('t' => 'title', 's' => 'summary', 'b' => 'text', 'c' => 'category', 'p' => 'picture');
	$values = array('t' => 'The oak table', 's' => 'It folds. It was made in 1990.', 'b' => site_keeper_second_try_guard_test_body(), 'c' => 'Oak', 'p' => 'a.jpg');
	$found = function ($sentences) use ($values, $roles) {
		return ws_keeper_try_found($values, $roles, $sentences);
	};

	pg_assert_same(array('It was made in 1990.'), $found(array('it' => 'It was made in 1990')));
	pg_assert_same(array('It also folds, and it is sold here.', 'The oak table'), $found(array('It also folds, and it is sold here.', 'The oak table')), 'the order of the list, without tags');
	pg_assert_same(array('The oak table weighs 1.990 g. It was made in 1990.'), $found(array('The oak table weighs 1.990 g. It was made in 1990.')), 'two sentences named as one');
	pg_assert_same(array(), $found(array('It was made in 1990.', 'It was made in 1991.')), 'one of them is not there');
	pg_assert_same(array(), $found(array('was made in 1990.')), 'a part of a sentence');
	pg_assert_same(array(), $found(array('Oak')), 'a category is no text');
	pg_assert_same(array(), $found(array('"."')));
	pg_assert_same(array(), $found(array()));
}

function test_site_keeper_second_try_guard_how_much_is_left()
{
	$short = 'ws_keeper_try_short';
	pg_assert_same('', $short(1000, 0, 900), '90 of 100 of what should be left');
	pg_assert_same('more', $short(1000, 0, 899));
	pg_assert_same('', $short(1000, 300, 630), 'a third may be what was named');
	pg_assert_same('more', $short(1000, 300, 629));
	pg_assert_same('', $short(1000, 500, 500), 'half of the first');
	pg_assert_same('half', $short(1000, 500, 499));
	pg_assert_same('half', $short(1000, 900, 100));
	pg_assert_same('empty', $short(1000, 1000, 0));
	pg_assert_same(5, ws_keeper_try_length('<p>It <b>is</b>.</p>'));
	pg_assert_same(ws_keeper_try_length('<p>It folds.</p>'), ws_keeper_try_length('<p>It folds.</p> <p><em>Written with AI.</em></p>'), 'the line about who wrote it is no text of its own');
}

function test_site_keeper_second_try_guard_which_rule_is_broken()
{
	$roles = array('t' => 'title', 's' => 'summary', 'b' => 'text', 'c' => 'category');
	$body = '<p>The oak table stands on four legs. It was made in 1990. It folds away and fits in a small room.</p>';
	$was = array('form' => 7, 'answers' => array('t' => 'The oak table', 's' => 'It was made in 1990.', 'b' => $body, 'c' => 'Oak'), 'files' => array('p' => 3));
	$broken = function ($answers, $more = array(), $named = array('It was made in 1990.')) use ($was, $roles) {
		return ws_keeper_try_broken($was, $more + array('answers' => $answers + $was['answers']) + $was, $roles, $named);
	};
	$out = str_replace('It was made in 1990. ', '', $body);

	pg_assert_same('', $broken(array('b' => $out, 's' => 'It was made.')));
	pg_assert_same('empty', $broken(array('b' => $out, 's' => '')), 'a filled part may not end empty');
	pg_assert_same('added', $broken(array('b' => $out)), 'it still stands in the summary');
	pg_assert_same('added', $broken(array('b' => $out . '<p>Buy it.</p>', 's' => 'It was made.')));
	pg_assert_same('other', $broken(array('b' => $out, 's' => 'It was made.', 'c' => 'Elm')), 'a category');
	pg_assert_same('other', $broken(array('b' => $out, 's' => 'It was made.', 'x' => 'New')), 'a part more');
	pg_assert_same('other', $broken(array('b' => $out, 's' => 'It was made.'), array('files' => array('p' => 4))), 'another picture');
	pg_assert_same('other', $broken(array('b' => $out, 's' => 'It was made.'), array('complete' => true)));
	pg_assert_same('half', $broken(array('b' => '<p>The oak table stands on four legs.</p>', 's' => 'It was made.'), array(), array('It was made in 1990.', 'It folds away and fits in a small room.')));
	pg_assert_same('other', ws_keeper_try_broken(array('answers' => array()), array('answers' => array()), $roles, array('x')));
}

function test_site_keeper_second_try_guard_the_writer_answers_with_replacements()
{
	$roles = array('t' => 'title', 'b' => 'text', 'c' => 'category');
	$values = array('c' => 'Oak', 't' => 'The oak table', 'b' => '<p>It "stands" &amp; folds.  It is new.</p><p>It is <b>old</b>.</p><p>It is old too.</p>');
	$edited = function ($edits) use ($values, $roles) {
		// As the answer is delivered and read again.
		return ws_keeper_try_edited($values, $roles, ws_ai_clean(ws_keeper_try_said($edits)));
	};
	$edit = function ($field, $from, $to) {
		return array('field' => $field, 'from' => $from, 'to' => $to);
	};

	pg_assert_same(array('f1' => 't', 'f2' => 'b'), ws_keeper_try_codes($values, $roles));
	pg_assert_same(array('b' => '<p>It "stands" &amp; folds.</p><p>It is <b>old</b>.</p><p>It is old too.</p>') + $values, array('b' => $edited(array($edit('f2', '  It is new.', '')))['b']) + $values);
	pg_assert_same('<p>It "stands" &amp; folds. It is new.</p><p>It is old too.</p>', $edited(array($edit('f2', 'It is <b>old</b>.', '')))['b'], 'an empty paragraph goes');
	pg_assert_same('The table', $edited(array($edit('f1', 'oak ', '')))['t']);
	pg_assert_same(null, $edited(array($edit('f2', 'It is', ''))), 'which one?');
	pg_assert_same(null, $edited(array($edit('f2', 'It was', ''))), 'not there');
	pg_assert_same(null, $edited(array($edit('f3', 'Oak', ''))), 'no such part');
	pg_assert_same(null, $edited(array($edit('c', 'Oak', ''))), 'a part by its name');
	pg_assert_same(null, $edited(array($edit('f1', 'oak', 'oak'))), 'nothing changed');
	pg_assert_same(null, $edited(array()));
	pg_assert_same(null, $edited('x'));
	pg_assert_same(null, $edited(array($edit('f1', '', 'x'))));
	pg_assert_same(null, $edited(array($edit('f1', 'oak ', ''), 'x')), 'half a list is none');
	pg_assert_same(null, $edited(array($edit('f1', 'oak ', str_repeat('x', 4000)))), 'nothing is cut');
	pg_assert_same(null, $edited(array_fill(0, 21, $edit('f1', 'oak ', ''))));
	pg_assert_same(null, ws_keeper_try_edited($values, $roles, 'words'));
}
