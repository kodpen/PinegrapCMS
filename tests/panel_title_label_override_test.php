<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The panel binds every [title] without .no-popover as a Bootstrap 6
 * popover, and Bootstrap's Tooltip._fixTitle() copies the title into
 * aria-label on an element with no aria-label and no text. On a form field
 * that also has a <label>, that aria-label replaces the label as the field's
 * accessible name, and the hint shows only on mouse hover. A labelled field
 * therefore carries no title: a hint that repeats the label is dropped, a
 * real hint is printed under the field with aria-describedby, and a field
 * whose label is only an icon gets its own aria-label.
 *
 * The same function writes aria-label on a <label> with a title and no text,
 * where the attribute is prohibited. Such a label says its words in a
 * .visually-hidden span beside the icon.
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

// Fields not fixed yet, as file => ids. The list only shrinks.
function panel_title_label_override_known()
{
	return array(
	);
}

// Every input, select and textarea in one source that has a title, no
// .no-popover, no aria-label, and a <label for> pointing at its id or an
// aria-labelledby. Returns "line id" strings.
function panel_title_label_override_find($source)
{
	$found = array();

	if (!preg_match_all('/<(input|select|textarea)\b[^>]*?\stitle\s*=[^>]*>/is', $source, $tags, PREG_OFFSET_CAPTURE)) {
		return $found;
	}

	foreach ($tags[0] as $tag) {
		list($markup, $offset) = $tag;

		if (preg_match('/no-popover|aria-label\s*=|type\s*=\s*\\\\?["\']?(hidden|submit|button|image|reset)\b/i', $markup)) {
			continue;
		}

		$id = '';

		// The id as written, a PHP or JS expression included.
		if (preg_match('/\sid\s*=\s*(\\\\?)(["\'])(.*?)\1\2/s', $markup, $match)) {
			$id = $match[3];
		}

		$labelled = (bool) preg_match('/aria-labelledby\s*=/i', $markup);

		if (!$labelled && $id !== '') {
			$labelled = (bool) preg_match('/\sfor\s*=\s*\\\\?["\']' . preg_quote($id, '/') . '\\\\?["\']/', $source);
		}

		if ($labelled) {
			$found[] = (substr_count(substr($source, 0, $offset), "\n") + 1) . ' ' . $id;
		}
	}

	return $found;
}

// Every <label> in one source that has a title and nothing but empty <i>
// icons inside. Returns the line numbers.
function panel_title_label_override_icon_labels($source)
{
	// No other label or icon inside the opening tag; a PHP expression there
	// may hold a ">".
	$open = '(?:(?!<\/?label\b|<i\b).)*?';

	preg_match_all('/<label\b' . $open . '\stitle\s*=' . $open . '>\s*(?:<i\b[^<]*><\/i>\s*)+<\/label>/is', $source, $labels, PREG_OFFSET_CAPTURE);

	$found = array();

	foreach ($labels[0] as $label) {
		$found[] = substr_count(substr($source, 0, $label[1]), "\n") + 1;
	}

	return $found;
}

// Panel PHP and panel JavaScript, as path => source.
function panel_title_label_override_sources()
{
	$root = PG_FUNCTIONS_DIR;
	$sources = array();
	$files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS));

	foreach ($files as $file) {
		$path = str_replace('\\', '/', substr($file->getPathname(), strlen($root) + 1));

		if (!preg_match('/\.(php|js)$/', $path) || preg_match('#(^|/)(lib|vendor|node_modules)/|\.min\.js$#', $path)) {
			continue;
		}

		$sources[$path] = file_get_contents($file->getPathname());
	}

	return $sources;
}

// The fields of every panel source. Returns "file:line id".
function panel_title_label_override_scan()
{
	$found = array();

	foreach (panel_title_label_override_sources() as $path => $source) {
		foreach (panel_title_label_override_find($source) as $hit) {
			$found[] = $path . ':' . $hit;
		}
	}

	return $found;
}

function test_panel_title_label_override_none()
{
	$known = panel_title_label_override_known();

	foreach (panel_title_label_override_scan() as $hit) {
		list($place, $id) = explode(' ', $hit, 2);
		$file = substr($place, 0, strrpos($place, ':'));

		if (isset($known[$file]) && in_array($id, $known[$file], true)) {
			continue;
		}

		pg_assert_true(false, $hit . ': a labelled field carries a title, whose popover replaces its label as the accessible name');
	}
}

// The finder sees a labelled field, a dynamic id and a JS-built one, and
// leaves alone a field without a label, a .no-popover one and an aria-label.
function test_panel_title_label_override_finder()
{
	$cases = array(
		'<label for="a">A</label><input id="a" title="Hint">' => array('1 a'),
		"<label for=\"' . h(\$id) . '\">A</label><input id=\"' . h(\$id) . '\" title=\"x\">" => array("1 ' . h(\$id) . '"),
		'html += \'<label for="b">B</label><select id="b" title="Hint"></select>\';' => array('1 b'),
		'<input aria-labelledby="h" title="Hint">' => array('1 '),
		'<input id="c" title="Hint">' => array(),
		'<label for="d">D</label><input id="d" class="no-popover" data-bs-toggle="tooltip" title="Hint">' => array(),
		'<label for="e">E</label><select id="e" aria-label="E" title="Hint"></select>' => array(),
		'<label for="f">F</label><input type="hidden" id="f" title="x">' => array(),
	);

	foreach ($cases as $source => $expected) {
		pg_assert_same($expected, panel_title_label_override_find($source), $source);
	}
}

// Icon labels not fixed yet, as file => how many. The list only shrinks.
function panel_title_label_override_known_icon_labels()
{
	return array(
		'product_builder.php' => 1,
	);
}

function test_panel_title_label_override_no_icon_only_label()
{
	$known = panel_title_label_override_known_icon_labels();

	foreach (panel_title_label_override_sources() as $path => $source) {
		$lines = panel_title_label_override_icon_labels($source);
		$allowed = isset($known[$path]) ? $known[$path] : 0;

		pg_assert_true(count($lines) <= $allowed, $path . ':' . implode(',', $lines) . ': a label with a title and only an icon gets an aria-label from the title popover; add a .visually-hidden span with its words');
	}
}

// A label with text, a hidden one or a ligature word, keeps no aria-label.
function test_panel_title_label_override_icon_label_finder()
{
	$cases = array(
		'<label for="a" title="A"><i class="bi bi-eye" aria-hidden="true"></i></label>' => array(1),
		"<label class=\"x\" title=\"' . h(\$row->name) . '\" for=\"a\">\n\t<i class=\"bi bi-' . h(\$icon) . '\"></i>\n</label>" => array(1),
		'<label for="a" title="A"><i class="bi bi-eye" aria-hidden="true"></i><span class="visually-hidden">A</span></label>' => array(),
		'<label for="a" title="A"><i class="material-icons">groups</i></label>' => array(),
		'<label for="a"><i class="bi bi-eye" aria-hidden="true"></i></label>' => array(),
		'<label for="a">A</label><span title="x"><i class="bi bi-eye"></i></label>' => array(),
	);

	foreach ($cases as $source => $expected) {
		pg_assert_same($expected, panel_title_label_override_icon_labels($source), $source);
	}
}

// The icon-labelled filter selects name themselves.
function test_panel_title_label_override_named_selects()
{
	$products = pg_test_read_source(PG_FUNCTIONS_DIR . '/view_products.php');
	pg_assert_true((bool) preg_match('/<select id="filter_select" aria-label="\' \. h\(lang\(\'Products shown\'\)\) \. \'"/', $products), 'view_products: #filter_select has its aria-label');

	$builder = pg_test_read_source(PG_FUNCTIONS_DIR . '/product_builder.php');
	pg_assert_true((bool) preg_match('/<select id="status" aria-label="\' \. h\(lang\(\'Enabled\'\)\) \. \'"/', $builder), 'product_builder: #status has its aria-label');
}

// A select named by its own aria-label keeps a hover title that says the
// same, not another screen's hint.
function test_panel_title_label_override_title_matches_name()
{
	$cases = array(
		'view_contacts.php' => array('contact_group' => 'Group'),
		'view_submitted_forms.php' => array('custom_form' => 'Custom Form', 'custom_form_fake' => 'Custom Form'),
	);

	foreach ($cases as $path => $selects) {
		$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $path);

		foreach ($selects as $id => $name) {
			pg_assert_true((bool) preg_match('/<select id="' . $id . '"[^>]*\stitle="\' \. lang\(\'' . preg_quote($name, '/') . '\'\) \. \'"/', $source), $path . ': #' . $id . ' title is ' . $name);
		}
	}
}

// A field without a visible label is named by its aria-label: the option text
// would otherwise name a select once the hover title is moved out of the way,
// and its hint is a compact tooltip that keyboard focus shows too.
function test_panel_title_label_override_unlabelled_hints_are_tooltips()
{
	$cases = array(
		'includes/forms/product_group_form.php' => array('input', array('select_all' => 'Select/Deselect All')),
		'includes/panel/explorer.php' => array('input', array('select_all' => 'Select/Deselect All')),
	);

	foreach ($cases as $path => $case) {
		$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $path);

		foreach ($case[1] as $id => $name) {
			pg_assert_true((bool) preg_match('/<' . $case[0] . '\s[^>]*id="' . $id . '"[^>]*>/', $source, $match), $path . ': #' . $id . ' found');
			pg_assert_contains("aria-label=\"' . h(lang('" . $name . "')) . '\"", $match[0], $path . ' #' . $id . ' aria-label');
			pg_assert_contains('data-bs-toggle="tooltip"', $match[0], $path . ' #' . $id . ' tooltip');
			pg_assert_true((bool) preg_match('/class="[^"]*\bno-popover\b/', $match[0]), $path . ' #' . $id . ' no-popover');
		}
	}
}

// The designer's property rows print their label without a for, so a select
// there is named by its own aria-label; a hint the row needs is a form-text
// under the select that aria-describedby points at, never a hover title.
function test_panel_title_label_override_designer_selects_named()
{
	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');

	pg_assert_true((bool) preg_match('/<select class="[^"]*\\bsd-cf-sn\\b[^"]*" data-s="confirm_page_id"[^>]*>/', $source, $match), 'confirm page select found');
	pg_assert_contains("aria-label=\"' + esc(_sdT('Page sent as the e-mail')) + '\"", $match[0], 'confirm page select aria-label');
	pg_assert_true((bool) preg_match('/class="[^"]*\\bno-popover\\b/', $match[0]), 'confirm page select no-popover');

	pg_assert_true((bool) preg_match('/<select class="[^"]*" data-img-loading[^>]*>/', $source, $match), 'loading select found');
	pg_assert_contains("aria-label=\"' + esc(_sdT('Loading attribute')) + '\"", $match[0], 'loading select aria-label');
	pg_assert_contains('aria-describedby="sd-img-loading-hint"', $match[0], 'loading select described by its hint');
	pg_assert_true(strpos($match[0], 'title=') === false, 'loading select has no title');
	pg_assert_contains('<div class="form-text small mb-0 mt-1" id="sd-img-loading-hint">', $source, 'loading hint printed under the select');
}
