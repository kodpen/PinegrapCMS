<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What the bare load of an ordinary request takes without OPcache: the loads
 * with their ceilings, and the one way they are measured, so that
 * tests/request_memory_limit_test.php and tools/measure_load.php speak of the
 * same figure.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER') && (PHP_SAPI !== 'cli')) {
	http_response_code(403);
	exit('Forbidden');
}

// Runs PHP code in a process of its own; array(exit code, output).
function pg_load_run($code, $limit, $settings = '')
{
	$file = tempnam(sys_get_temp_dir(), 'pg_load_');

	file_put_contents($file, '<?php
define("PG_FUNCTIONS_DIR", ' . var_export(dirname(__DIR__) . '/pinegrap', true) . ');
' . $code);

	$lines = array();
	$exit = 1;

	exec(escapeshellarg(PHP_BINARY) . ' -d opcache.enable_cli=0 -d memory_limit=' . $limit . ' -d display_errors=1 ' . $settings . ' ' . escapeshellarg($file) . ' 2>&1', $lines, $exit);

	unlink($file);

	return array($exit, implode("\n", $lines));
}

// Each load: its ceiling in MB, the limit it is read under and its code. A
// ceiling is the higher figure of PHP 7.1 and the newest PHP plus 2, rounded,
// read in a checkout whose path is as long as CI's
// (/home/runner/work/PinegrapCMS/PinegrapCMS): each file's compiled code holds
// its path, and 38 letters more are 1 to 2 MB.
// The second has every widget file a drawn page can bring, a new one counted by
// itself: all but the layouts the Page Design Studio offers.
// The first three have to leave a request its own 16 MB and 12 more under PHP's
// default; the others do not fit it, live by the raise
// (pg_memory_limit_raise()) and may only not grow. The general job loads its
// part of the Workspace; a tick with something due loads the whole module,
// which the Site API line holds and guards.
function pg_loads()
{
	return array(
		"a visitor's page" => array(76, '128M', ''),
		"a visitor's page with every widget kind" => array(86, '128M', 'foreach (glob(PG_FUNCTIONS_DIR . "/includes/fn/widgets_*.php") as $file) { if (!in_array(basename($file), array("widgets_gallery.php", "widgets_region_starters.php"), true)) { require_once($file); } }'),
		'a panel screen' => array(81, '128M', 'require_once(PG_FUNCTIONS_DIR . "/includes/workspace/parts.php"); ws_part("dashboard");'),
		'the general job, nothing due' => array(82, '256M', 'require_once(PG_FUNCTIONS_DIR . "/includes/workspace/parts.php"); ws_part("job");'),
		'a Site API call' => array(136, '256M', 'define("PG_API_ENTRY", true); define("PG_INIT_LOADED", true); require_once(PG_FUNCTIONS_DIR . "/includes/api/bootstrap.php"); require_once(PG_FUNCTIONS_DIR . "/includes/workspace/api.php");'),
	);
}

// Whether the Turkish word index stands in data/temp, built once by a process
// that is not measured: in a fresh checkout the first load would build it and
// read higher than the next. Where the folder takes no file, lang() reads the
// whole language, about 20 MB more, and no figure can be held to a ceiling.
function pg_load_index_ready()
{
	static $ready = null;

	if ($ready === null) {
		list(, $output) = pg_load_run('
define("SOFTWARE_LANGUAGE", "tr");
require_once(PG_FUNCTIONS_DIR . "/functions.php");
lang("Save");
echo "index:" . (is_file(PG_FUNCTIONS_DIR . "/data/temp/lang_tr.idx") ? 1 : 0);', '256M');
		$ready = (substr($output, -7) === 'index:1');
	}

	return $ready;
}

// The peak of a load in MB, with 2000 words of a page read in Turkish:
// array('used' => …, 'stepped' => …), or the output as a string when the
// process ended before. The ceilings are held against 'used', what the code
// takes. 'stepped' is what PHP took from the system for it, in steps of 2 MB:
// a few lines of code can move it by a whole step.
function pg_load_peak($load)
{
	if (!pg_load_index_ready()) {
		return 'pinegrap/data/temp takes no file, so the word index of Turkish is missing and the whole language would be measured';
	}

	list($exit, $output) = pg_load_run('
define("ECOMMERCE", true);
define("SOFTWARE_LANGUAGE", "tr");
require_once(PG_FUNCTIONS_DIR . "/functions.php");
' . $load[2] . '
$words = array_keys((array) json_decode((string) file_get_contents(PG_FUNCTIONS_DIR . "/includes/local/tr/s.json"), true));
foreach (array_slice($words, 0, 2000) as $word) {
	lang((string) $word);
}
echo "peak:" . memory_get_peak_usage(false) . ":" . memory_get_peak_usage(true);', $load[1]);

	if (($exit !== 0) || !preg_match('/peak:(\d+):(\d+)$/', $output, $found)) {
		return $output;
	}

	return array('used' => $found[1] / 1048576, 'stepped' => $found[2] / 1048576);
}

// One line of a load's figures, the same in the test and the tool.
function pg_load_line($name, $load, $peak)
{
	return sprintf('%s, bare load in Turkish: %.2f MB used of its %d (%.0f in steps of 2) on PHP %s', $name, $peak['used'], $load[0], $peak['stepped'], PHP_VERSION);
}
