<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the fields a form list or form item view widget sends to the
 * translation: which of them the editor marks as seemingly not shown
 * (_swPrintedNames() and _swFieldPrinted() in style_designer.src.js), the
 * flags the editor's list needs from the server, and that a field switched
 * out of the translation never keeps the page out of the search engines
 * (helpers/record_fields_verdict_run.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// An untranslated field holds a record's own page back while it is switched
// on, and no longer once it is switched off; a list never holds its page back.
function test_widget_translated_fields_switched_off_field_is_no_noindex()
{
	$lines = array();
	exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/record_fields_verdict_run.php') . ' 2>&1', $lines);
	$out = json_decode(implode("\n", $lines), true);
	pg_assert_true(is_array($out), 'the helper answers: ' . implode("\n", $lines));

	pg_assert_same(true, $out['active'], 'the page is drawn in German');
	pg_assert_same('Gartengeschichte', $out['item_on']['title']);
	pg_assert_same(array(3, true), array($out['item_on']['total'], $out['item_on']['noindex']), 'two untranslated fields hold the record\'s page back');

	pg_assert_same('Gartengeschichte', $out['item_off']['title'], 'the field left on is translated');
	pg_assert_same('A note nobody prints', $out['item_off']['note'], 'the switched-off field as written');
	pg_assert_same(array(1, false), array($out['item_off']['total'], $out['item_off']['noindex']), 'and neither it nor one the store never met counts');

	pg_assert_same(false, $out['list_on']['noindex'], 'a list\'s records never count');
	pg_assert_same(false, $out['list_off']['noindex']);
}

// What counts as shown: a binding, a list of the record's values, a token in
// any text, attribute or code, by each name the field answers to.
function test_widget_translated_fields_seem_shown()
{
	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);
	$source = _test_blocks_slice('    // ── Fields a record widget seems to print', '    // ── end of fields a record widget');
	pg_assert_true($source !== '', 'the designer has the guess');
	if ($code !== 0 || $source === '') {
		return;
	}

	$js = $source . <<<'JS'
var node = function (props, kids) { return { type: 'semantic', props: props, children: kids || [] }; };
var layout = node({ tag: 'div' }, [
	node({ tag: 'h2', text: 'Sample', _bindings: { text: 'Title' } }),
	node({ tag: 'p', text: 'By ^^author^^ in {{city}}' }),
	node({ tag: 'a', _attrs: [{ name: 'data-x', value: '^^in-attr^^' }], _bindings: { href: '__detail_url' } }),
	{ type: 'content', props: { contentType: 'custom_html', html: '<b>^^when%%d.m.Y%%^^</b>' } },
	node({ tag: 'span', _bindings: { text: 'uzun_aciklama', show_if: 'only_tested' }, _bindParams: { show_if: { operand: '^^only_operand^^' } } }),
	node({ tag: 'i', text: 'label only', _bindings: { text: 'labelled__label' } }),
	{ type: 'loop_area', props: { source: 'form_record.split', sourceArg: 'tags' }, children: [] },
	{ type: 'loop_area', props: { source: 'product.images', sourceArg: 'not_a_field' }, children: [] },
	node({ tag: 'b', customName: 'unused' })
]);
var names = _swPrintedNames([layout, null]);
var is = function (ff, cfg, record) { return _swFieldPrinted(ff, names, cfg || {}, !!record); };
console.log(JSON.stringify({
	shown: ['title', 'author', 'city', 'in-attr', 'when', 'tags'].map(function (n) { return is({ name: n }); }),
	hidden: ['only_tested', 'only_operand', 'labelled', 'not_a_field', 'unused', ''].map(function (n) { return is({ name: n }); }),
	label: is({ name: 'f9', label: 'Uzun Açıklama' }),
	role: [is({ name: 'x', rss_field: 'title' }), is({ name: 'x', rss_field: 'title' }, {}, true)],
	titleField: [is({ name: 'x' }, { title_field: 'X' }), is({ name: 'x' }, { title_field: 'X' }, true)],
	empty: _swFieldPrinted({ name: '', label: '' }, names, {}, true)
}));
JS;
	$file = tempnam(sys_get_temp_dir(), 'pgtrfields');
	file_put_contents($file, $js);
	$out = array();
	exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	unlink($file);
	pg_assert_same(0, $code, implode("\n", $out));

	$answer = json_decode(implode("\n", $out), true);
	pg_assert_same(array_fill(0, 6, true), $answer['shown']);
	pg_assert_same(array_fill(0, 6, false), $answer['hidden'], 'a test, an operand, a label, another list\'s argument and an element\'s name show nothing');
	pg_assert_same(true, $answer['label'], 'a binding typed from the label');
	pg_assert_same(array(false, true), $answer['role'], 'the title field titles the record\'s page');
	pg_assert_same(array(false, true), $answer['titleField']);
	pg_assert_same(false, $answer['empty'], 'a field without a name');
}

// The list stands on what the server says: the right, the field's state for
// every role, and whether a save sends texts out.
function test_widget_translated_fields_server_flags()
{
	$panel = file_get_contents(PG_FUNCTIONS_DIR . '/includes/panel/shared_component.php');
	pg_assert_contains("['may_fields'] = \$sc_form_may ? 1 : 0;", $panel);

	require_once(PG_FUNCTIONS_DIR . '/includes/designer_access.php');
	$row = array('id' => 4, 'name' => 'title', 'label' => 'Title', 'type' => 'text box', 'office_use_only' => 0, 'rss_field' => '');
	$seen = pg_designer_form_fields_seen(array($row + array('translate_values' => '0'), $row));
	pg_assert_same('0', $seen[0]['translate_values'], 'a content editor sees the field as it is');
	pg_assert_same(false, isset($seen[1]['translate_values']), 'nothing is said where the column is missing');

	$js = file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	pg_assert_contains("_cfFlagOn(ff.office_use_only)", $js, 'a field only the staff sees is marked');
	pg_assert_contains("(may ? '' : ' disabled')", $js, 'the switches are closed without the right to the form');

	pg_assert_contains("'auto'      => pg_tr_auto_sends(),", file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/translate.php'));
}
