<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the day the shipped design templates date their samples from
 * (pg_design_template_now() and pg_design_template_today() in
 * includes/fn/designer.php): one moment for the whole request, so parts read
 * on both sides of midnight still agree, and no template reads the clock on
 * its own.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// The places of a PHP source that read the current time themselves:
// time(), date() without a moment, strtotime() and DateTime of a phrase
// counted from now. Comments do not count.
function _test_tplday_clock_reads($source)
{
	$code = '';
	foreach (token_get_all($source) as $t) {
		if (is_array($t) && in_array($t[0], array(T_COMMENT, T_DOC_COMMENT), true)) continue;
		$code .= is_array($t) ? $t[1] : $t;
	}
	$call = '(?<![\w$>:])';
	$text = '\s*(?:\'[^\']*\'|"[^"]*")?\s*';
	preg_match_all('/' . $call . 'time\(\s*\)|' . $call . '(?:gm)?date\(' . $text . '\)|' . $call . 'strtotime\(' . $text . '\)|'
		. 'new\s+\\\\?DateTime(?:Immutable)?\s*(?:\(' . $text . '\)|;)|' . $call . 'date_create(?:_immutable)?\(' . $text . '\)/', $code, $m);
	return $m[0];
}

function test_design_template_day_finds_a_clock_read()
{
	$reads = "<?php \$a = time(); \$b = date('Y-m-d'); \$c = strtotime('tomorrow'); \$d = new DateTime('today'); \$e = new DateTime();";
	pg_assert_same(array('time()', "date('Y-m-d')", "strtotime('tomorrow')", "new DateTime('today')", 'new DateTime()'), _test_tplday_clock_reads($reads), 'each read is found');
	$fixed = "<?php // time()\n\$time(); \$kit->time(); \$b = date('N', \$ts); \$c = strtotime('+1 day', \$ts); \$d = new DateTime(\$day);";
	pg_assert_same(array(), _test_tplday_clock_reads($fixed), 'a moment given is no read');
}

// The samples of one template are read from several files and at several
// moments of a request; each counts from pg_design_template_today() or
// pg_design_template_now().
function test_design_template_day_no_template_reads_the_clock()
{
	$dir = PG_FUNCTIONS_DIR . '/includes/design_templates/';
	$files = array_merge(glob($dir . '*.php'), glob($dir . '*/*.php'));
	pg_assert_true(count($files) > 100, 'the template files are found');
	$found = array();
	foreach ($files as $file) {
		$reads = _test_tplday_clock_reads(file_get_contents($file));
		if ($reads) $found[substr($file, strlen($dir))] = $reads;
	}
	pg_assert_same(array(), $found, 'no template reads the clock itself');
}

// The tests of the templates count from the same day.
function test_design_template_day_the_tests_count_from_it_too()
{
	$found = array();
	foreach (glob(__DIR__ . '/design_*_test.php') as $file) {
		if (basename($file) === basename(__FILE__)) continue;
		$reads = _test_tplday_clock_reads(file_get_contents($file));
		if ($reads) $found[basename($file)] = $reads;
	}
	pg_assert_same(array(), $found, 'no template test reads the clock itself');
}

function test_design_template_day_is_one_day_for_the_request()
{
	$now = pg_design_template_now();
	pg_assert_true($now > 0 && $now <= time(), 'the moment it was first asked');
	pg_assert_same($now, pg_design_template_now(), 'and the same after');
	pg_assert_same(date('Y-m-d', $now), pg_design_template_today(), 'its day');
}
