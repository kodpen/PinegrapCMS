<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the buttons and the large figures of the designer's ready-made
 * blocks on a dark page without a colour palette. Every block of the Blocks
 * palette is built by the designer's own code under Node and its tree is
 * read: an outline button's text is 3.43:1 (primary) or 3.29:1 (secondary)
 * there and needs 4.5:1, and a figure in the bare primary colour is 2.96:1 on
 * a grey band and needs 3:1.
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

// Every block of the palette as type => tree; null without Node.
function pg_test_outline_block_trees()
{
	static $trees = false;
	if ($trees !== false) {
		return $trees;
	}
	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);
	if ($code !== 0) {
		return $trees = null;
	}

	// The designer's closure, its two block functions handed out just before
	// it returns; the page it runs in is a stand-in that answers everything.
	$js = str_replace("\r\n", "\n", (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js'));
	$return = "\n    return {\n        init: function (cfg) {";
	pg_assert_same(1, substr_count($js, $return), 'the designer returns its interface once');
	$js = str_replace($return, "\n    globalThis.__pgBlocks = { make: createFromPalette, items: _sdBlockPaletteItems };" . $return, $js);
	$page = "var el = new Proxy(function () {}, { get: function (t, k) { return k === Symbol.toPrimitive ? function () { return ''; } : el; }, apply: function () { return el; }, construct: function () { return el; } });\n"
		. "globalThis.window = globalThis; globalThis.addEventListener = function () {};\n"
		. "['document', 'jQuery', '\$', 'localStorage', 'sessionStorage', 'location'].forEach(function (k) { Object.defineProperty(globalThis, k, { value: el, configurable: true, writable: true }); });\n";
	$families = '';
	foreach (glob(PG_FUNCTIONS_DIR . '/assets/js/style_designer_blocks_*.js') as $file) {
		$families .= pg_test_read_source($file) . "\n";
	}
	$answer = "var trees = {};\n"
		. "__pgBlocks.items().forEach(function (it) { trees[it.extra.componentType] = __pgBlocks.make('component', it.extra); });\n"
		. "require('fs').writeFileSync(process.argv[2], JSON.stringify(trees));\n"
		. "process.exit(0);\n";

	$script = tempnam(sys_get_temp_dir(), 'pgoutline');
	$answered = tempnam(sys_get_temp_dir(), 'pgoutline');
	file_put_contents($script, $page . $js . "\n" . $families . $answer);
	$out = array();
	exec('node ' . escapeshellarg($script) . ' ' . escapeshellarg($answered) . ' 2>&1', $out, $code);
	$trees = json_decode((string) file_get_contents($answered), true);
	unlink($script);
	unlink($answered);
	pg_assert_same(0, $code, substr(implode("\n", $out), -500));
	return $trees = is_array($trees) ? $trees : array();
}

// The faults of one tree, each once: an outline button, and text in the bare
// primary colour on a grey band ($surface is the nearest background class; a
// card brings the page's own). On the page colour of a part that stays light
// (data-bs-theme="light" with bg-body) an outline label reads in both modes.
function pg_test_outline_block_faults($node, $surface = 'bg-body')
{
	$props = isset($node['props']) ? $node['props'] : array();
	$classes = preg_split('/\s+/', trim(isset($props['cssClass']) ? (string) $props['cssClass'] : ''));
	$variant = isset($props['variant']) ? (string) $props['variant'] : '';
	$name = !empty($props['text']) ? $props['text'] : (isset($props['customName']) ? $props['customName'] : '');
	$faults = array();
	foreach (isset($props['_attrs']) ? $props['_attrs'] : array() as $attr) {
		if ($attr['name'] === 'data-bs-theme') {
			$surface = $attr['value'] === 'light' && in_array('bg-body', $classes, true) ? 'light' : 'bg-body';
		}
	}
	if ($surface !== 'light' && (preg_grep('/^btn-outline-/', $classes) || strpos($variant, 'outline-') === 0 || !empty($props['outline']))) {
		$faults['outline button: ' . $name] = true;
	}
	if ($surface !== 'light') {
		$surface = in_array('card', $classes, true) ? 'bg-body' : $surface;
		foreach (preg_grep('/^(text-)?bg-/', $classes) as $class) {
			$surface = $class;
		}
	}
	$icon = isset($props['contentType']) && $props['contentType'] === 'icon';
	if (!$icon && !empty($props['text']) && in_array('text-primary', $classes, true) && in_array($surface, array('bg-body-tertiary', 'bg-body-secondary'), true)) {
		$faults['primary figure on grey: ' . $name] = true;
	}
	foreach (isset($node['children']) ? $node['children'] : array() as $child) {
		$faults += array_flip(pg_test_outline_block_faults($child, $surface));
	}
	return array_keys($faults);
}

function test_designer_blocks_outline_buttons_and_figures_read_in_dark_mode()
{
	$trees = pg_test_outline_block_trees();
	if ($trees === null) {
		return;
	}
	pg_assert_true(count($trees) > 300, 'every block of the palette is built');
	pg_assert_true(!empty($trees['hero-centered']) && !empty($trees['zoo-today']), 'the general blocks and the families are among them');
	$faults = array();
	foreach ($trees as $type => $tree) {
		foreach (is_array($tree) ? pg_test_outline_block_faults($tree) : array('not built') as $fault) {
			$faults[] = $type . ': ' . $fault;
		}
	}
	pg_assert_same(array(), $faults, 'a button is btn-primary or btn-secondary, a figure on grey text-body-emphasis');
}

function test_designer_blocks_outline_check_tells_faults_from_good_markup()
{
	$node = function ($class, $children = array(), $more = array()) {
		return array('type' => 'semantic', 'props' => array('cssClass' => $class) + $more, 'children' => $children);
	};
	$figure = $node('display-6 text-primary', array(), array('text' => '1'));
	$bad = array(
		'primary class' => $node('p-3', array($node('btn btn-outline-primary px-4'))),
		'grey class' => $node('btn btn-sm btn-outline-secondary'),
		'variant' => $node('', array(), array('variant' => 'outline-primary')),
		'outline prop' => $node('', array(), array('variant' => 'primary', 'outline' => true)),
		'light theme without its surface' => $node('', array($node('btn btn-outline-primary')), array('_attrs' => array(array('name' => 'data-bs-theme', 'value' => 'light')))),
		'figure on grey' => $node('py-5 bg-body-tertiary', array($node('row', array($figure)))),
	);
	foreach ($bad as $label => $tree) {
		pg_assert_same(1, count(pg_test_outline_block_faults($tree)), $label);
	}
	$good = array(
		'filled' => $node('p-3', array($node('btn btn-primary'), $node('btn btn-secondary'))),
		'figure on the page' => $node('py-5', array($figure)),
		'figure on a card in a grey band' => $node('bg-body-tertiary', array($node('card', array($figure)))),
		'toggle labels on a light surface' => $node('btn-group bg-body', array($node('btn btn-outline-primary')), array('_attrs' => array(array('name' => 'data-bs-theme', 'value' => 'light')))),
		'icon on grey' => $node('bg-body-tertiary', array($node('text-primary', array(), array('contentType' => 'icon', 'text' => 'x')))),
	);
	foreach ($good as $label => $tree) {
		pg_assert_same(array(), pg_test_outline_block_faults($tree), $label);
	}
}
