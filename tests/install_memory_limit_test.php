<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The installer under PHP's default memory_limit: the Design step of
 * install/index.php reads its list of templates in a process of its own with
 * 128 MB, and every template still names the starter layouts its tile asks
 * the editor's code for.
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

function test_install_memory_limit_design_step_list_fits_the_default_limit()
{
	$call = install_memory_limit_test_call();
	$kinds = install_memory_limit_test_kinds();

	pg_assert_true($call !== '' && $kinds !== '', 'the step\'s list and its tiles\' kinds are found in install/index.php');

	$file = tempnam(sys_get_temp_dir(), 'pg_install_memory_');

	file_put_contents($file, '<?php
define("ECOMMERCE", true);
require_once(' . var_export(PG_FUNCTIONS_DIR . '/functions.php', true) . ');
require_once(PG_FUNCTIONS_DIR . "/includes/install/design.php");
$kinds = array();
$pages = array();
$install_design_templates = ' . $call . ';
foreach ($install_design_templates as $design_template) {
	$kinds[$design_template["id"]] = ' . $kinds . ';
	$pages[$design_template["id"]] = (string) key(pg_design_template_preview_pages($design_template));
}
echo "answer:" . json_encode(array("kinds" => $kinds, "pages" => $pages));');

	$lines = array();
	$code = 1;

	exec(escapeshellarg(PHP_BINARY) . ' -d memory_limit=128M -d display_errors=1 ' . escapeshellarg($file) . ' 2>&1', $lines, $code);

	unlink($file);

	$output = implode("\n", $lines);

	pg_assert_same(0, $code, 'the list is read under 128 MB: ' . substr($output, 0, 300));

	$at = strpos($output, 'answer:');
	$answer = ($at === false) ? null : json_decode(substr($output, $at + 7), true);

	pg_assert_true(is_array($answer), 'the process answers');

	if (!is_array($answer)) {
		return;
	}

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
