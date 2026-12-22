<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for which warning the visual designer shows when a selection enters
 * a shared component or a system widget: a shared component proper keeps
 * its warning, a widget other pages also place is warned about as a
 * widget, and a widget placed only on the open page shows none. The helper
 * is cut out of assets/js/style_designer.src.js and run under Node; on a
 * machine without Node those cases are skipped.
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

function designer_shared_warning_test_source()
{
	return (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
}

// Runs $expr against _sdSharedWarnKind(); null without Node.
function designer_shared_warning_test_run($expr)
{
	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);

	if ($code !== 0) {
		return null;
	}

	$source = designer_shared_warning_test_source();
	$from = strpos($source, '    function _sdSharedWarnKind(');
	pg_assert_true($from !== false, 'the designer has _sdSharedWarnKind()');
	$to = strpos($source, "\n    }\n", $from);
	$fn = substr($source, $from, $to + 7 - $from);

	$file = tempnam(sys_get_temp_dir(), 'pgsw');
	file_put_contents($file, $fn . 'process.stdout.write(JSON.stringify(' . $expr . '));');
	$result = array();
	exec('node ' . escapeshellarg($file) . ' 2>&1', $result, $code);
	unlink($file);
	pg_assert_same(0, $code, 'node ran: ' . implode("\n", $result));

	return json_decode(implode("\n", $result), true);
}

// A shared component proper is always warned about as a component
function test_designer_shared_warning_component_always()
{
	$kind = designer_shared_warning_test_run('[_sdSharedWarnKind(false, 0), _sdSharedWarnKind(false, 3)]');
	if ($kind === null) {
		return;
	}
	pg_assert_same(array('component', 'component'), $kind);
}

// A system widget placed elsewhere too is warned about as a widget
function test_designer_shared_warning_widget_elsewhere()
{
	$kind = designer_shared_warning_test_run('_sdSharedWarnKind(true, 2)');
	if ($kind === null) {
		return;
	}
	pg_assert_same('widget', $kind);
}

// A system widget placed only on this page shows no warning
function test_designer_shared_warning_widget_only_here()
{
	$kind = designer_shared_warning_test_run('_sdSharedWarnKind(true, 0)');
	if ($kind === null) {
		return;
	}
	pg_assert_same('', $kind);
}

// The warning is decided once per component, marked only when shown
function test_designer_shared_warning_marked_when_shown()
{
	$source = designer_shared_warning_test_source();
	pg_assert_true(strpos($source, "_sdSharedWarnKind(_isWidget, _isWidget ? _swOtherPlacements(_wsid).length : 0)") !== false, 'the selection asks the rule with the other placements');
	pg_assert_true((bool) preg_match('/if \(_kind\) \{\s*_sharedWarned\[_wsid\] = true;/', $source), 'only a shown warning marks the component as warned');
}
