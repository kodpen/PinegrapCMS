<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the pure parts of tools/overlap.php: reading signatures and calls
 * from a source, what changed between two of them, where two PRs meet, and
 * which issue or plan step a PR's title and body name.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// The tool returns before its command line part when PG_TEST_RUNNER is set.
require_once(dirname(__DIR__) . '/tools/overlap.php');

// A PR's side of overlap_functions(), from its files' sources before and
// after: path => array(before, after).
function overlap_test_side(array $files, array $wanted)
{
	$differences = array();
	$before = array();
	$after = array();

	foreach ($files as $path => $pair) {
		$differences[$path] = overlap_difference(overlap_signatures('<?php ' . $pair[0]), overlap_signatures('<?php ' . $pair[1]));
		$before = array_merge($before, overlap_calls('<?php ' . $pair[0], array_flip($wanted)));
		$after = array_merge($after, overlap_calls('<?php ' . $pair[1], array_flip($wanted)));
	}

	return array(overlap_signature_changes($differences), overlap_difference($before, $after)[1]);
}

function test_overlap_signature_is_read_however_it_is_wrapped()
{
	$one = overlap_signatures('<?php function pg_a(array $x, $y = array(1, 2), ?int &$z = null): ?string { return ""; }');
	$two = overlap_signatures("<?php\n/** function pg_b(\$no) */\nfunction  pg_a (\n\tarray \$x, // first\n\t\$y = array(1, 2,),\n\t?int &\$z=null\n) : ?string\n{\n}\n");

	pg_assert_same(array(array('pg_a', 'pg_a(array $x, $y = array(1, 2), ?int &$z = null): ?string')), $one);
	pg_assert_same($one, $two);
}

function test_overlap_signature_of_methods_and_nested_functions()
{
	$source = '<?php namespace Geo; class Map extends Base { public static function &read($a) { $f = function ($q) use ($a) { return "{$q[0]} ${a}"; }; } abstract function b(); }'
		. ' $x = new class($m) { function hidden() {} }; $n = Map::class; interface I { function c(\Geo\Map $m); } if (!function_exists("d")) { function d(...$rest) {} }';
	$found = overlap_signatures($source);

	pg_assert_same(array('geo\map::read', 'geo\map::b', 'geo\i::c', 'geo\d'), array_column($found, 0));
	pg_assert_same(array('Map::&read($a)', 'Map::b()', 'I::c(\Geo\Map $m)', 'd(...$rest)'), array_column($found, 1));
}

function test_overlap_a_function_written_in_a_string_is_none()
{
	pg_assert_same(array(), overlap_signatures('<?php $code = "function pg_a() {}"; use function Geo\pg_b; $f = function () {};'));
}

function test_overlap_calls_of_the_wanted_functions()
{
	$source = '<?php function pg_a($x) {} pg_a(1, array(2, 3)); \pg_a($b); $o->pg_a(); $o?->pg_a(4); Map::pg_a(5); self::pg_a(6); new \Geo\Map(7); other(pg_a(8)); $s = "$pg_a( pg_a("; pg_b();';
	$found = overlap_calls($source, array('pg_a' => 1, '__construct' => 1));

	pg_assert_same(array(
		array('pg_a', 'pg_a(1, array(2, 3))'),
		array('pg_a', '\pg_a($b)'),
		array('->pg_a', 'pg_a()'),
		array('->pg_a', 'pg_a(4)'),
		array('map::pg_a', 'pg_a(5)'),
		array('->pg_a', 'pg_a(6)'),
		array('map::__construct', 'new \Geo\Map(7)'),
		array('pg_a', 'pg_a(8)'),
	), $found);
}

function test_overlap_a_bracket_among_a_strings_words_closes_nothing()
{
	pg_assert_same(array(array('pg_a', 'pg_a("$x)", 2)')), overlap_calls('<?php pg_a("$x)", 2);', array('pg_a' => 1)));
}

function test_overlap_old_calls_fit()
{
	pg_assert_same(array('$a', '$b = array(1, 2)', '...$c'), overlap_arguments('x($a, $b = array(1, 2), ...$c): int'));
	pg_assert_same(array(), overlap_arguments('x()'));
	pg_assert_true(overlap_old_calls_fit('x($a)', 'x($a, $b = 0)'));
	pg_assert_true(!overlap_old_calls_fit('x($a)', 'x($a, $b)'));
	pg_assert_true(!overlap_old_calls_fit('x($a, $b = 0)', 'x($a)'));
	pg_assert_true(!overlap_old_calls_fit('x($a, $b = 0)', 'x($a, $c = 1, $b = 0)'));
}

function test_overlap_both_change_one_signature()
{
	$old = 'function form_content($item, $number) {}';
	$a = overlap_test_side(array('pinegrap/includes/fn/content.php' => array($old, 'function form_content($item, $number, $part = 0) {}')), array('form_content'));
	$b = overlap_test_side(array('pinegrap/includes/fn/content.php' => array($old, 'function form_content($item, $number, $form = null) {}')), array('form_content'));

	pg_assert_same(array(array('form_content', 'both', 0, array())), overlap_functions($a, $b));
}

function test_overlap_one_changes_the_signature_the_other_a_call()
{
	$a = overlap_test_side(array('a.php' => array('function pg_a($x) {}', 'function pg_a($x, $y) {}')), array('pg_a'));
	$calls = overlap_test_side(array('b.php' => array('pg_a(1);', 'pg_a(1); pg_a(2);')), array('pg_a'));
	$moved = overlap_test_side(array('b.php' => array('pg_a(1);', ''), 'c.php' => array('', 'pg_a( 1 );')), array('pg_a'));

	pg_assert_same(array(array('pg_a', 'call', 0, array('pg_a(2)'))), overlap_functions($a, $calls));
	pg_assert_same(array(array('pg_a', 'call', 1, array('pg_a(2)'))), overlap_functions($calls, $a));
	pg_assert_same(array(), overlap_functions($a, $moved), 'a call moved as it was');
}

function test_overlap_new_gone_and_moved_functions()
{
	$new = overlap_test_side(array('a.php' => array('', 'function pg_new() {}')), array());
	$also = overlap_test_side(array('b.php' => array('', 'function pg_new($x) {}')), array());
	$gone = overlap_test_side(array('a.php' => array('function pg_old() {}', '')), array('pg_old'));
	$caller = overlap_test_side(array('c.php' => array('', 'pg_old();')), array('pg_old'));
	$moved = overlap_test_side(array('a.php' => array('function pg_old() {}', ''), 'd.php' => array('', 'function pg_old() {}')), array());

	pg_assert_same(array(array('pg_new', 'added', 0, array())), overlap_functions($new, $also));
	pg_assert_same(array(array('pg_old', 'call', 0, array('pg_old()'))), overlap_functions($gone, $caller));
	pg_assert_same(array(), overlap_functions($gone, $gone), 'both remove it');
	pg_assert_same(array(), $moved[0], 'a function moved as it was');
}

function test_overlap_methods_meet_by_class_or_by_name()
{
	$a = overlap_test_side(array('a.php' => array('class Map { function read($x) {} }', 'class Map { function read($x, $y) {} }')), array('read'));
	$object = overlap_test_side(array('b.php' => array('', '$m->read(1);')), array('read'));
	$other_class = overlap_test_side(array('b.php' => array('', 'Chart::read(1); read(2);')), array('read'));

	pg_assert_same(array(array('map::read', 'call', 0, array('read(1)'))), overlap_functions($a, $object));
	pg_assert_same(array(), overlap_functions($a, $other_class));
}

function test_overlap_a_stand_in_of_a_test_helper_meets_only_its_own_file()
{
	$one = overlap_test_side(array('tests/helpers/one.php' => array('', 'function lang($text) {}')), array());
	$two = overlap_test_side(array('tests/helpers/two.php' => array('', 'function lang($text) {}')), array());
	$test = overlap_test_side(array('tests/a_test.php' => array('', 'function test_a() {}')), array());

	pg_assert_same(array(), overlap_functions($one, $two));
	pg_assert_same(1, count(overlap_functions($one, $one)));
	pg_assert_same(1, count(overlap_functions($test, $test)));
}

function test_overlap_files_named()
{
	$paths = array('pinegrap/includes/fn/bundles.php', 'pinegrap/includes/fn/bundles_list.php', 'tools/lint.php');

	pg_assert_same(array($paths[0]), overlap_files_named($paths, array('./pinegrap/includes/fn/bundles.php')));
	pg_assert_same(array($paths[0]), overlap_files_named($paths, array('includes\fn\bundles.php')));
	pg_assert_same(array($paths[0], $paths[1], $paths[2]), overlap_files_named($paths, array('includes/fn/', 'tools')));
	pg_assert_same(array(), overlap_files_named($paths, array('bundles.php')));
}

function test_overlap_common_files()
{
	pg_assert_same('language files', overlap_common_file('pinegrap/includes/local/tr/a.php'));
	pg_assert_same('the migration files', overlap_common_file('pinegrap/includes/migrations/2026.11.0.php'));
	pg_assert_same('generated files', overlap_common_file('docs/memory/workflow/INDEX.md'));
	pg_assert_same('generated files', overlap_common_file('pinegrap/assets/js/workspace.min.js'));
	pg_assert_same('', overlap_common_file('docs/memory/workflow/overlap-tool.md'));
	pg_assert_same('', overlap_common_file('pinegrap/view_order.php'));
}

function test_overlap_issues()
{
	pg_assert_same(array(5), array_keys(overlap_issues('[fix] #5 — Title', '')));
	pg_assert_same(array(1, 2), array_keys(overlap_issues('[perf] #1, #2 — Parts', 'Seen beside #77.')));
	pg_assert_same(array(3, 4, 6), array_keys(overlap_issues('x', "Fixes #3, #4 and #6\n\nAs #7 did.")));
	pg_assert_same(array(8), array_keys(overlap_issues('x', 'Closes kodpen/pinegrapcms#8: a title')));
	pg_assert_same(array(9), array_keys(overlap_issues('x', 'resolves https://github.com/kodpen/PinegrapCMS/issues/9')));
	pg_assert_same(array(10), array_keys(overlap_issues('x', 'Bulgu: #10')));
	pg_assert_same(array(), overlap_issues('Prefix #11', 'It prefixes #12; after #13 landed.'));

	pg_assert_true(overlap_names_issue('after #13 landed', 13));
	pg_assert_true(overlap_names_issue('see /issues/13.', 13));
	pg_assert_true(!overlap_names_issue('after #130 landed, &#13; and abc#13', 13));
}

function test_overlap_steps_of_a_title()
{
	pg_assert_same(array('order-exchanges', array('EX4')), overlap_steps('[plan:order-exchanges] EX4, first half — Counts of 2 orders'));
	pg_assert_same(array('x', array('AB1', 'AB2')), overlap_steps('[plan:x.md] AB1, AB2 — topic'));
	pg_assert_same(array('design', array('4')), overlap_steps('[plan:design] 4 — The 12 pages'));
	pg_assert_same(array('x', array()), overlap_steps('[plan:x] Close-out — one switch'));
	pg_assert_same(array('', array()), overlap_steps('[fix] #5 — AB1'));

	$titles = array(7 => '[plan:x] AB1 — One', 8 => '[plan:x-steps-2] AB1, AB2 — Two', 9 => '[plan:x] AB10 — Ten');
	pg_assert_same(array(7 => array('AB1'), 8 => array('AB1', 'AB2')), overlap_step_holders('x', array('AB1', 'AB2'), $titles, array()));
}

function test_overlap_options()
{
	pg_assert_same(20184, overlap_options(array('--pr=#20184'))['pr']);
	pg_assert_same(array('a.php', 'b.php'), overlap_options(array('--files=a.php, b.php', '--issue=5'))['files']);

	foreach (array(array(), array('--pr=1', '--all'), array('--pr=x'), array('--files='), array('--step=AB1'), array('--files=a', '--pr=1')) as $wrong) {
		pg_assert_true(is_string(overlap_options($wrong)), implode(' ', $wrong));
	}
}
