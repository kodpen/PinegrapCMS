<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the class dedupe of the visual designer (deduplicateCssClass()
 * in assets/js/style_designer.src.js): a new class replaces the one of the same
 * family at the same breakpoint and leaves the other breakpoints alone, so
 * d-none and d-md-block can sit together. The function and its prefix list
 * are cut out of the script and run under Node (skipped without Node).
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

// Runs each [cssClass, newClass] through deduplicateCssClass(), or [a, b, 'same']
// through _sdClassSameFamily() (the Attributes panel's conflict mark); null without Node.
function designer_class_dedupe_test_run($cases)
{
	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);

	if ($code !== 0) {
		return null;
	}

	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	$list_from = strpos($source, '    var CLASS_MUTEX_PREFIXES = [');
	$from = strpos($source, '    function _sdClassFamily(');
	pg_assert_true($list_from !== false && $from !== false, 'the designer has the prefix list, _sdClassFamily() and deduplicateCssClass()');

	if ($list_from === false || $from === false) {
		return null;
	}

	$list = substr($source, $list_from, strpos($source, '];', $list_from) + 2 - $list_from);
	// _sdClassFamily(), _sdClassSameFamily() and deduplicateCssClass() stand together.
	$dedupe = strpos($source, '    function deduplicateCssClass(', $from);
	pg_assert_true($dedupe !== false, 'deduplicateCssClass() follows _sdClassFamily()');

	if ($dedupe === false) {
		return null;
	}

	$function = substr($source, $from, strpos($source, "\n    function ", $dedupe + 10) - $from);
	$file = tempnam(sys_get_temp_dir(), 'pgdedupe');
	file_put_contents($file, $list . "\n" . $function . "\n"
		. 'console.log(JSON.stringify(' . json_encode($cases) . '.map(function (c) { return c[2] === "same" ? _sdClassSameFamily(c[0], c[1]) : deduplicateCssClass(c[0], c[1]); })));');
	$out = array();
	exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	unlink($file);
	pg_assert_same(0, $code, implode("\n", $out));

	return json_decode(implode("\n", $out), true);
}

function test_designer_class_dedupe_by_breakpoint()
{
	$cases = array(
		// A responsive class leaves the base and the other breakpoints.
		array('d-none', 'd-md-block'),
		array('d-none d-md-block', 'd-lg-flex'),
		array('d-none d-md-block', 'd-md-flex'),
		array('d-none d-md-block', 'd-flex'),
		array('p-3 p-md-5', 'p-4'),
		array('p-3 p-md-5', 'p-md-2'),
		array('flex-column flex-md-row', 'flex-row'),
		array('justify-content-center', 'justify-content-lg-between'),
		array('text-center fw-bold', 'fw-normal'),
		array('shadow shadow-sm', 'shadow-lg'),
		array('bg-primary text-white', 'bg-body'),
		array('card my-class', 'col-6'),
		array('', 'd-md-block'),
		// Only known background colours replace each other.
		array('bg-body', 'bg-gradient'),
		array('bg-primary bg-gradient', 'bg-danger'),
		array('bg-gradient', 'bg-a'),
		array('bg-a bg-gradient', 'bg-body-secondary'),
		array('bg-primary-subtle bg-hero', 'bg-white'),
		array('bg-primary bg-opacity-50', 'bg-opacity-75'),
	);

	$result = designer_class_dedupe_test_run($cases);

	if ($result === null) {
		return;
	}

	pg_assert_same(array(
		'd-none',
		'd-none d-md-block',
		'd-none',
		'd-md-block',
		'p-md-5',
		'p-3',
		'flex-md-row',
		'justify-content-center',
		'text-center',
		'',
		'text-white',
		'card my-class',
		'',
		'bg-body',
		'bg-gradient',
		'bg-gradient',
		'bg-a bg-gradient',
		'bg-hero',
		'bg-primary',
	), $result);
}

function test_designer_class_conflict_same_family()
{
	$result = designer_class_dedupe_test_run(array(
		array('bg-gradient', 'bg-primary', 'same'),
		array('bg-hero', 'bg-dark', 'same'),
		array('bg-danger', 'bg-primary', 'same'),
		array('d-md-block', 'd-none', 'same'),
		array('d-md-block', 'd-md-flex', 'same'),
		array('card', 'card', 'same'),
	));

	if ($result === null) {
		return;
	}

	pg_assert_same(array(false, false, true, false, true, false), $result);
}
