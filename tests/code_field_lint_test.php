<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for which code fields of pg_code_editor_attach() are checked for
 * syntax errors: a Dynamic Region's bare PHP is not, a page layout (HTML
 * with PHP blocks) is.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// The options each field hands to the facade, by name. Drawn in a PHP process
// of its own: the field's first script names the facade on OUTPUT_PATH, which
// the tests after this one must not find defined. Null without exec().
function code_field_lint_options()
{
	if (!function_exists('exec') || !defined('PHP_BINARY') || (PHP_BINARY === '')) {
		return null;
	}

	$file = @tempnam(sys_get_temp_dir(), 'pgcodelint');

	if ($file === false) {
		return null;
	}

	file_put_contents($file, '<?php' . "\n"
		. "define('PG_TEST_RUNNER', true);\n"
		. "define('OUTPUT_PATH', '/');\n"
		. "define('OUTPUT_SOFTWARE_DIRECTORY', 'pinegrap');\n"
		. 'require ' . var_export(PG_FUNCTIONS_DIR . '/functions.php', true) . ";\n"
		. "require_once PG_FUNCTIONS_DIR . '/includes/forms/dynamic_region_form.php';\n"
		. "echo json_encode(array("
		. "'off' => pg_code_editor_attach(array('id' => 'code', 'code_type' => 'php', 'lint' => false)),"
		. "'on' => pg_code_editor_attach(array('id' => 'code', 'code_type' => 'php', 'lint' => true)),"
		. "'php' => pg_code_editor_attach(array('id' => 'code', 'code_type' => 'php')),"
		. "'plain' => pg_code_editor_attach(array('id' => 'code', 'code_type' => 'plain')),"
		. "'region' => pg_dynamic_region_form_cards('news', 'if (\$a<b) {}')));\n");

	$out = array();
	$code = 1;
	@exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);
	$fields = json_decode(implode("\n", $out), true);

	pg_assert_same(0, $code, 'drawn: ' . implode("\n", array_slice($out, 0, 8)));

	if (!is_array($fields)) {
		pg_assert_true(false, 'the process answers');
		return null;
	}

	foreach ($fields as $name => $html) {
		$found = preg_match('/var options = (\{.*\});/', $html, $match);
		pg_assert_same(1, $found, $name . ': the field prints its options');
		$fields[$name] = $found ? json_decode($match[1], true) : array();
	}

	return $fields;
}

function test_code_field_lint_property_turns_the_check_off()
{
	$fields = code_field_lint_options();

	if ($fields === null) {
		return;
	}

	pg_assert_same(false, $fields['off']['lint'] ?? null, 'lint => false');
	pg_assert_same('html', $fields['off']['language'] ?? null, 'the colours stay');
	pg_assert_false(isset($fields['on']['lint']), 'lint => true leaves the check on');
	pg_assert_false(isset($fields['php']['lint']), 'a PHP field without the property is checked');
	pg_assert_same(false, $fields['plain']['lint'] ?? null, 'plain text is never checked');
}

// A region's code is bare PHP; with the HTML grammar "$i<count(" and "$a<b"
// read as tags.
function test_code_field_lint_is_off_for_a_dynamic_region()
{
	$fields = code_field_lint_options();

	if ($fields === null) {
		return;
	}

	pg_assert_same(false, $fields['region']['lint'] ?? null, 'the PHP Code Snippet field');
}

// A page layout and a generated layout are HTML with PHP blocks: a tag left
// open there is a real fault.
function test_code_field_lint_stays_on_for_layouts()
{
	foreach (array('edit_page_layout.php', 'includes/templates/generate_layout.php') as $file) {
		$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);
		$found = preg_match('/pg_code_editor_attach\(array\((.*?)\)\)/s', $source, $match);

		pg_assert_same(1, $found, $file . ' attaches the editor');
		pg_assert_false(strpos($match[1] ?? '', "'lint'") !== false, $file . ' keeps the syntax check');
	}
}
