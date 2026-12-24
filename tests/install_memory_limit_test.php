<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The installer under PHP's default memory_limit: the Design step of
 * install/index.php reads its list of templates in a process of its own with
 * 128 MB, and every template still names the starter layouts its tile asks
 * the editor's code for. The step reads the templates from their index
 * (pinegrap/includes/install/design_index.php), which shows what the
 * templates' own files show.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// The call install/index.php fills $install_design_templates with.
function install_memory_limit_test_call()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/install/index.php');

	return preg_match('/\$install_design_templates = (\w+\(\));/', $source, $match) ? $match[1] : '';
}

// The starter kinds a tile carries, as install/index.php writes them: the
// expression inside its data-kinds attribute.
function install_memory_limit_test_kinds()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/install/index.php');

	return preg_match('/data-kinds="\' \. h\(json_encode\((.+?)\)\) \. \'" data-home=/', $source, $match) ? $match[1] : '';
}

// Megabytes the step's list has to leave free under 128 MB: the installer's
// page takes some 5 more, and the code grows a little with every landing.
const INSTALL_MEMORY_LIMIT_TEST_FREE = 10;

// Templates the index may lack or hold an older reading of: a landing writes
// it (tools/merge_train.php), and each one read from its files costs 1 MB.
const INSTALL_MEMORY_LIMIT_TEST_STALE = 20;

// Runs PHP code in a process of its own that has loaded the product as the
// step does; array(exit code, output).
function install_memory_limit_test_run($code, $limit)
{
	$file = tempnam(sys_get_temp_dir(), 'pg_install_memory_');

	file_put_contents($file, '<?php
define("ECOMMERCE", true);
require_once(' . var_export(PG_FUNCTIONS_DIR . '/functions.php', true) . ');
require_once(PG_FUNCTIONS_DIR . "/includes/install/design.php");
' . $code);

	$lines = array();
	$exit = 1;

	exec(escapeshellarg(PHP_BINARY) . ' -d opcache.enable_cli=0 -d memory_limit=' . $limit . ' -d display_errors=1 ' . escapeshellarg($file) . ' 2>&1', $lines, $exit);

	unlink($file);

	return array($exit, implode("\n", $lines));
}

function test_install_memory_limit_design_step_list_fits_the_default_limit()
{
	$call = install_memory_limit_test_call();
	$kinds = install_memory_limit_test_kinds();

	pg_assert_true($call !== '' && $kinds !== '', 'the step\'s list and its tiles\' kinds are found in install/index.php');

	// In a translation, whose words are 20 MB more than English.
	list($code, $output) = install_memory_limit_test_run('
define("SOFTWARE_LANGUAGE", "tr");
$kinds = array();
$pages = array();
$install_design_templates = ' . $call . ';
foreach ($install_design_templates as $design_template) {
	$kinds[$design_template["id"]] = ' . $kinds . ';
	$pages[$design_template["id"]] = (string) key(pg_design_template_preview_pages($design_template));
}
echo "answer:" . json_encode(array("kinds" => $kinds, "pages" => $pages, "peak" => memory_get_peak_usage(true)));', '128M');

	pg_assert_same(0, $code, 'the list is read under 128 MB: ' . substr($output, 0, 300));

	$at = strpos($output, 'answer:');
	$answer = ($at === false) ? null : json_decode(substr($output, $at + 7), true);

	pg_assert_true(is_array($answer), 'the process answers');

	if (!is_array($answer)) {
		return;
	}

	$peak = $answer['peak'] / 1048576;

	fwrite(STDOUT, sprintf("the installer's Design step in Turkish: peak %.1f MB of 128 on PHP %s\n", $peak, PHP_VERSION));

	pg_assert_true($peak <= 128 - INSTALL_MEMORY_LIMIT_TEST_FREE, sprintf('the list leaves at least %d MB of 128 free, its peak is %.1f MB: run php tools/build_design_index.php if many templates are read from their files, else look at what functions.php loads (docs/memory/platform/install-memory-limit.md)', INSTALL_MEMORY_LIMIT_TEST_FREE, $peak));

	pg_assert_true(count($answer['kinds']) > 40, 'every shipped template is offered');

	// A shop template and one without a shop against the whole template the
	// installation loads when the form is posted.
	foreach (array('pinegrap-store', 'pinegrap-law') as $id) {
		$whole = pg_design_template($id);
		$expected = pg_design_template_starter_kinds($whole, true);

		pg_assert_true(count($expected) > 0, $id . ' leaves layouts to the editor');
		pg_assert_same($expected, isset($answer['kinds'][$id]) ? $answer['kinds'][$id] : null, $id . ': the tile asks for every layout the installation needs');
		pg_assert_same((string) key(pg_design_template_preview_pages($whole)), isset($answer['pages'][$id]) ? $answer['pages'][$id] : null, $id . ': the same home page');
	}
}

// The index against the templates themselves, in the source language and in a
// translation. A template changed since the index was built is read from its
// files on both sides, so a pull request that changes one stays green.
function test_install_memory_limit_index_shows_what_the_templates_show()
{
	list($code, $output) = install_memory_limit_test_run('
$answer = array("stale" => array(), "wrong" => array(), "count" => 0);
$index = pg_install_design_index();
foreach (glob(PG_FUNCTIONS_DIR . "/includes/design_templates/*.php") as $file) {
	$id = basename($file, ".php");
	$answer["count"]++;
	if (!isset($index[$id]["hash"]) || ($index[$id]["hash"] !== pg_install_design_index_hash($file))) {
		$answer["stale"][] = $id;
	}
}
foreach (array("en", "tr") as $language) {
	pg_tr_hold_language($language, function () use ($language, &$answer) {
		$read = array_map("pg_install_design_index_shown", pg_install_ui_design_templates());
		$whole = array_map("pg_install_design_index_shown", pg_install_ui_design_templates(array()));
		if (array_keys($read) !== array_keys($whole)) {
			$answer["wrong"][] = $language . ": the list or its order";
		}
		foreach ($whole as $id => $shown) {
			if (!isset($read[$id]) || ($read[$id] !== $shown)) {
				$answer["wrong"][] = $language . ": " . $id;
			}
		}
	});
}
echo "answer:" . json_encode($answer);', '-1');

	$at = strpos($output, 'answer:');
	$answer = ($at === false) ? null : json_decode(substr($output, $at + 7), true);

	pg_assert_true(($code === 0) && is_array($answer), 'the process answers: ' . substr($output, 0, 300));

	if (!is_array($answer)) {
		return;
	}

	pg_assert_true($answer['count'] > 40, 'the shipped templates are found');
	pg_assert_same(array(), $answer['wrong'], 'the index shows what the templates show; run php tools/build_design_index.php and commit pinegrap/includes/design_templates/index.json');
	pg_assert_true(count($answer['stale']) <= INSTALL_MEMORY_LIMIT_TEST_STALE, count($answer['stale']) . ' templates are read from their files, not from the index; run php tools/build_design_index.php and commit pinegrap/includes/design_templates/index.json');
}

// A template's hash is the same on a checkout with Windows line endings, and
// another once a part in its folder changes or is added.
function test_install_memory_limit_index_hash()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/install/design_index.php');

	$folder = sys_get_temp_dir() . '/pg_design_index_' . getmypid();
	@mkdir($folder);
	@mkdir($folder . '/one');
	$file = $folder . '/one.php';
	$part = $folder . '/one/parts.php';

	file_put_contents($file, "<?php\nreturn 1;\n");
	file_put_contents($part, "<?php\n\$a = 1;\n");
	$hash = pg_install_design_index_hash($file);

	file_put_contents($file, "<?php\r\nreturn 1;\r\n");
	file_put_contents($part, "<?php\r\n\$a = 1;\r\n");
	pg_assert_same($hash, pg_install_design_index_hash($file), 'line endings do not count');

	file_put_contents($part, "<?php\n\$a = 2;\n");
	pg_assert_true($hash !== pg_install_design_index_hash($file), 'a changed part');

	file_put_contents($part, "<?php\n\$a = 1;\n");
	file_put_contents($folder . '/one/more.php', "<?php\n");
	pg_assert_true($hash !== pg_install_design_index_hash($file), 'a part added');

	foreach (array($folder . '/one/more.php', $part, $file) as $path) {
		@unlink($path);
	}

	@rmdir($folder . '/one');
	@rmdir($folder);
}
