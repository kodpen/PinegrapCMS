<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for Delete on a part a system widget cannot do without (a main
 * loop area, the Data view part, a wrapper holding one): where the editor
 * asks to delete the widget's placement on the open page and where it
 * keeps the toast (_sdWidgetDeleteCase(), run under Node, skipped without
 * it), and the hooks that route every delete path through the question.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// The source of function `$name` in style_designer.src.js, '' when absent.
function designer_delete_widget_ask_fn($src, $name)
{
	$at = strpos($src, 'function ' . $name . '(');

	if ($at === false) {
		return '';
	}

	$depth = 0;
	$i = strpos($src, '{', $at);

	for ($n = strlen($src); $i < $n; $i++) {
		if ($src[$i] === '{') {
			$depth++;
		} elseif (($src[$i] === '}') && (--$depth === 0)) {
			break;
		}
	}

	return substr($src, $at, $i - $at + 1);
}

function designer_delete_widget_ask_js()
{
	return (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
}

function test_designer_delete_widget_case()
{
	$fn = designer_delete_widget_ask_fn(designer_delete_widget_ask_js(), '_sdWidgetDeleteCase');
	pg_assert_true($fn !== '', 'the case is decided in the editor');
	$out = array();
	$code = 1;

	if (($fn === '') || !function_exists('exec') || (@exec('node --version 2>&1', $out, $code) === false) || ($code !== 0)) {
		return;
	}

	$file = @tempnam(sys_get_temp_dir(), 'pgdw');

	if ($file === false) {
		return;
	}

	$script = <<<'JS'
var place = { type: 'shared_ref' };
var out = {
    ask: _sdWidgetDeleteCase({ sid: 7, widget: true, place: place, onPage: true, multi: false }),
    multi: _sdWidgetDeleteCase({ sid: 7, widget: true, place: place, onPage: true, multi: true }),
    nested: _sdWidgetDeleteCase({ sid: 7, widget: true, place: place, onPage: false, multi: false }),
    nopage: _sdWidgetDeleteCase({ sid: 7, widget: true, place: null, onPage: false, multi: false }),
    layout: _sdWidgetDeleteCase({ sid: 0, widget: false, place: null, onPage: false, multi: false }),
    plain: _sdWidgetDeleteCase({ sid: 3, widget: false, place: place, onPage: true, multi: false }),
    none: _sdWidgetDeleteCase(null)
};
JS;
	file_put_contents($file, $fn . "\n" . $script . "\nconsole.log(JSON.stringify(out));\n");
	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);
	pg_assert_same(0, $code, implode("\n", $out));
	$r = json_decode(implode("\n", $out), true);
	pg_assert_same('ask', $r['ask'] ?? null, 'a widget placed on the open page is asked about');
	pg_assert_same('multi', $r['multi'] ?? null, 'not with several elements selected');
	pg_assert_same('nested', $r['nested'] ?? null, 'not for a widget placed inside a shared component');
	pg_assert_same('nopage', $r['nopage'] ?? null, 'not when the open page does not show the widget');
	pg_assert_same('nopage', $r['layout'] ?? null, 'nor for a widget layout opened on its own');
	pg_assert_same('nopage', $r['plain'] ?? null, 'nor for a component that is no system widget');
	pg_assert_same('nopage', $r['none'] ?? null, 'nothing known');
}

function test_designer_delete_widget_ask_hooks()
{
	$js = designer_delete_widget_ask_js();
	$on_delete = designer_delete_widget_ask_fn($js, 'onDelete');
	pg_assert_contains('if (_sdDeleteProtectedAsk(node)) return;', $on_delete, 'Delete on a protected part asks about the widget');
	pg_assert_same(false, strpos($on_delete, '_blockDeleteWithToast(') !== false, 'it no longer only refuses');
	pg_assert_contains("_sdT('Delete the widget…')", $js, 'the toolbar button names what it does');
	pg_assert_contains("_sdT('Delete the widget')", designer_delete_widget_ask_fn($js, '_sdDeleteProtectedAsk'), 'the question offers to delete the widget');
	pg_assert_contains('onDelete(place)', designer_delete_widget_ask_fn($js, '_sdDeleteProtectedAsk'), 'which deletes its placement as Delete on its outer box does');
	pg_assert_contains("_blockDeleteWithToast(node)", designer_delete_widget_ask_fn($js, '_sdPlacePart'), 'a move out of the widget stays refused');
	pg_assert_same(0, substr_count($js, 'if (_blockDeleteWithToast(n)) return;'), 'the multi-selection deletes say where the widget is deleted');
}
