<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The Label Designer (PgBarcode.LabelEditor, assets/js/backend.src.js) names
 * a selected element by its kind and its field's name in the panel's
 * language, never by the stored key, and offers the Align and Weight choices
 * translated while the template keeps the stored values. Runs in Node;
 * skipped where Node cannot run.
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

// Runs the PgBarcode part with a small stand-in for the page, whose pgLang()
// puts every text in brackets; null when Node cannot run.
function label_designer_field_names_run($body)
{
	if (!function_exists('exec')) {
		return null;
	}

	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);

	if ($code !== 0) {
		return null;
	}

	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/backend.src.js');
	$export = strpos($source, "\n    window.PgBarcode = {");
	$start = strrpos(substr($source, 0, (int) $export), "\n(function (window) {\n");
	$end = strpos($source, "\n}(window));\n", (int) $export);

	pg_assert_true($export !== false && $start !== false && $end !== false, 'backend.src.js holds the PgBarcode part');

	$part = substr($source, $start, $end - $start) . "\n}(window));\n";

	$script = <<<'JS'
var window = {};
function pgLang(text) { return '[' + text + ']'; }
function node(tag) {
	return { tag: tag, style: {}, children: [], classList: { add: function () {} }, dataset: {},
		appendChild: function (c) { this.children.push(c); return c; },
		addEventListener: function (n, f) { this['on_' + n] = f; }, setAttribute: function () {} };
}
var document = { createElement: node, createElementNS: function (n, t) { return node(t); } };
var pgUI = { range: { bubble: function () {} } };
function all(n, out) { out.push(n); n.children.forEach(function (c) { all(c, out); }); return out; }
function editor(el) {
	var e = Object.create(window.PgBarcode.LabelEditor.prototype);
	e.options = {}; e.panel = node('div'); e.selected = el.id; e.render = function () {}; e._fireChange = function () {};
	e.template = { label: { width: 60, height: 40 }, elements: [el] };
	return e;
}
function panel(el) { var e = editor(el); e._renderPanel(); return all(e.panel, []); }
function head(el) {
	el.id = 'x';
	return panel(el).filter(function (n) { return n.tag === 'div' && /font-weight:600/.test(n.style.cssText || ''); })
		.map(function (n) { return [n.textContent, /text-transform/.test(n.style.cssText)]; })[0];
}
function drawn(el) { var d = node('div'); editor(el)._renderTextEl(d, el); return d.children[0].textContent; }
JS;
	$script .= "\n" . $part . "\nprocess.stdout.write(JSON.stringify((function () {" . $body . "})()));\n";

	$file = @tempnam(sys_get_temp_dir(), 'pglabelnames');

	if ($file === false) {
		return null;
	}

	file_put_contents($file, $script);
	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);

	pg_assert_same(0, $code, 'the Node script runs: ' . implode("\n", array_slice($out, 0, 8)));

	return json_decode(implode("\n", $out), true);
}

function test_label_designer_head_names_the_kind_and_the_field()
{
	$heads = label_designer_field_names_run("return [
		{ type: 'image', field: 'product_image' }, { type: 'text', field: 'short_description' }, { type: 'text', field: 'sku' },
		{ type: 'text', field: 'attributes' }, { type: 'text', field: 'price' }, { type: 'text', field: 'unit_price' }, { type: 'text', field: 'content' }, { type: 'barcode' }, { type: 'rect' },
		{ type: 'image' }, { type: 'text', field: 'custom' }, { type: 'text', field: 'some_old_key' }].map(head);");

	if ($heads === null) {
		return;
	}

	$dash = " \u{2014} ";

	pg_assert_same(array(
		'[Image]' . $dash . '[Product Image]',
		'[Text]' . $dash . '[Product Name]',
		'[Text]' . $dash . '[SKU]',
		'[Text]' . $dash . '[Attributes]',
		'[Text]' . $dash . '[Price]',
		'[Text]' . $dash . '[Unit price (e.g. per kg)]',
		'[Text]' . $dash . '[Content]',
		'[Barcode]',
		'[Rectangle]',
		'[Image]',
		'[Text]',
		'[Text]',
	), array_column($heads, 0), 'kind and field name, no stored key');
	pg_assert_same(array(false), array_values(array_unique(array_column($heads, 1))), 'no style-sheet capitals');
}

function test_label_designer_choices_are_translated_and_store_their_values()
{
	$result = label_designer_field_names_run("
		var el = { id: 'x', type: 'text', field: 'sku', align: 'center', fontWeight: 'bold' };
		var selects = panel(el).filter(function (n) { return n.tag === 'select'; });
		var options = selects.map(function (s) { return s.children.map(function (o) { return [o.value, o.textContent, !!o.selected]; }); });
		selects[0].value = 'right'; selects[0].on_change();
		var formats = panel({ id: 'x', type: 'barcode', barcodeType: 'EAN13' }).filter(function (n) { return n.tag === 'select'; })[0];
		return { options: options, align: el.align, formats: formats.children.map(function (o) { return o.textContent; }) };");

	if ($result === null) {
		return;
	}

	pg_assert_same(array(
		array(array('left', '[Left]', false), array('center', '[Center]', true), array('right', '[Right]', false)),
		array(array('normal', '[Normal]', false), array('bold', '[Bold]', true)),
	), $result['options'], 'the words are translated, the values are not');
	pg_assert_same('right', $result['align'], 'the stored value');
	pg_assert_same(array('CODE128', 'EAN13', 'CODE39', 'UPC'), $result['formats'], 'a format name is a name');
}

function test_label_designer_canvas_sample_uses_the_same_names()
{
	$texts = label_designer_field_names_run("return [
		drawn({ type: 'text', field: 'short_description', label: 'Product Name' }), drawn({ type: 'text', field: 'sku', label: 'SKU' }),
		drawn({ type: 'text', field: 'attributes', label: 'Attributes' }), drawn({ type: 'text', field: 'custom', text: 'Made in Texas' }),
		drawn({ type: 'text', field: 'unit_price' }), drawn({ type: 'text', field: 'content' })];");

	if ($texts === null) {
		return;
	}

	pg_assert_same(array('[Product Name]', '[SKU]', '[Attributes]', 'Made in Texas', '0.00 / kg', '[Content]: 250 g'), $texts, 'a typed text stays as typed');
}

function test_label_designer_chips_read_the_same_list()
{
	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/backend.src.js');

	pg_assert_same(1, preg_match('/\nfunction pgLabelTemplateForm\(root, opts, saved\) \{.*?\n\}\n/s', $source, $match), 'the chips are built there');
	pg_assert_contains('window.PgBarcode.fieldName(f.key)', $match[0]);
	pg_assert_contains("{ key: 'unit_price', icon: ", $match[0]);
	pg_assert_contains("{ key: 'content', icon: ", $match[0]);
	pg_assert_false(strpos($match[0], "_L('Product Image')") !== false, 'no second list of names');
}

// pgLang() knows only the words the panel's head hands to the page: a text
// left out of that list stays English in every other language.
function test_label_designer_texts_are_handed_to_the_page()
{
	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/backend.src.js');
	$output = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/output.php');

	$start = strpos($source, 'NAMES OF THE STORED KEYS');
	$end = strpos($source, 'window.PgBarcode = {', (int) $start);

	pg_assert_true($start !== false && $end !== false, 'the designer is found');
	pg_assert_true(preg_match_all("/pgLang\\('((?:[^'\\\\]|\\\\.)*)'\\)/", substr($source, $start, $end - $start), $matches) > 40, 'its texts are read');

	$missing = array();

	foreach (array_unique($matches[1]) as $text) {
		$text = str_replace("\\u00b0", "\u{b0}", $text);

		if (strpos($output, "'" . $text . "' => lang('" . $text . "')") === false) {
			$missing[] = $text;
		}
	}

	pg_assert_same(array(), $missing, 'every text of the designer is in the list');
}
