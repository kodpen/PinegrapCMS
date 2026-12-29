<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The canvas sample error of the Messages element, the placeholders of the comments block
 * region and of the components the site prints only as a marker are
 * editor chrome (the site prints the real content instead), so the designer's canvas audit leaves them out: each
 * carries the sd-editor-ph class and _SD_CANVAS_AUDIT_SKIP lists it.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function designer_audit_editor_placeholder_test_source()
{
	return (string) file_get_contents(dirname(__DIR__) . '/pinegrap/assets/js/style_designer.src.js');
}

function test_designer_audit_editor_placeholder_skip_list_has_class()
{
	$source = designer_audit_editor_placeholder_test_source();
	$from = strpos($source, 'var _SD_CANVAS_AUDIT_SKIP =');
	pg_assert_true($from !== false, 'the audit skip list is in the designer');
	$list = substr($source, $from, strpos($source, ';', $from) - $from);
	pg_assert_true(strpos($list, '.sd-editor-ph') !== false, 'the skip list leaves out .sd-editor-ph');
}

function test_designer_audit_editor_placeholder_messages_marked()
{
	$source = designer_audit_editor_placeholder_test_source();
	$at = strpos($source, "esc(_sdT('Sample error: please fill in the required fields.'))");
	pg_assert_true($at !== false, 'the Messages sample error is in the designer');
	$render = substr($source, strrpos(substr($source, 0, $at), 'render: function'), 1600);
	pg_assert_true(strpos($render, "d.className = CONTENT.messages.alertClass('error', p) + ' sd-editor-ph'") !== false, 'the Messages sample error carries sd-editor-ph');
}

function test_designer_audit_editor_placeholder_comments_marked()
{
	$source = designer_audit_editor_placeholder_test_source();
	$at = strpos($source, "esc(_sdT('Comments Area'))");
	pg_assert_true($at !== false, 'the comments block placeholder is in the designer');
	$before = substr($source, $at - 600, 600);
	pg_assert_true(strpos($before, '<div class="sd-editor-ph"') !== false, 'the comments block placeholder carries sd-editor-ph');
}

// The class names a render() gives the placeholder it draws before $text.
function designer_audit_editor_placeholder_test_render_class($text)
{
	$source = designer_audit_editor_placeholder_test_source();
	$at = strpos($source, $text);
	pg_assert_true($at !== false, 'the placeholder is in the designer: ' . $text);
	$render = substr($source, strrpos(substr($source, 0, $at), 'render: function'), $at);
	$render = substr($render, 0, strpos($render, $text));

	return preg_match("/d\\.className = ([^;]+);/", $render, $m) ? $m[1] : '';
}

// Placeholders the site prints only as a marker (<!--pg-carousel:…-->,
// <!--pg-variant-attr:…-->, the breadcrumb marker): the product detail page
// opened with low-contrast badges on them. The applied offers node draws
// the cart's box (tests/cart_closed_blocks_test.php checks its mark).
function test_designer_audit_editor_placeholder_marker_components_marked()
{
	$texts = array(
		"esc(_sdCarouselSampleNote(p))",
		"esc(_sdT('Variant Attribute Template'))",
		"esc(_sdT('Prints nothing here: only a catalog or product page widget draws the breadcrumb.'))",
	);

	foreach ($texts as $text) {
		pg_assert_true(strpos(designer_audit_editor_placeholder_test_render_class($text), 'sd-editor-ph') !== false, 'carries sd-editor-ph: ' . $text);
	}
}

// What the editor fades on the canvas (a "Shown when" field, a part the page
// draws nothing for, an empty list, the element being dragged) is faded by a
// filter: the contrast check counts "opacity" as the page's own. Only the
// editor's own chrome and a switched-off element, both left out of the audit,
// may set it.
function test_designer_audit_editor_fading_is_not_opacity()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	$chrome = '/\.(sd-persistent-note|sd-part-kind|sd-shared-placeholder|sd-ghost-note|sd-binding-off|sd-loop-empty-cell|sd-custom-php-placeholder|sd-tb|sd-chip|sd-session-chip|sd-loop-band|sd-dz)\b|::(after|before)/';
	$bad = array();

	foreach (explode("\n", $source) as $line) {
		if (preg_match("/^\s*'(\.sd-|td\.|th\.|tr\.|body\.sd-)/", $line) && preg_match('/^([^{]*)\{[^}]*[\s;{]opacity:/', trim($line), $m) && !preg_match($chrome, $m[1])) {
			$bad[] = trim($m[1]);
		}
	}

	pg_assert_same(array(), $bad, 'no page element is faded with opacity');
	pg_assert_false(strpos($source, 'wrapper.style.opacity') !== false, 'nor a dragged one');
	pg_assert_contains("sd-dragging > ' + _SD_FX_EL + ' { filter:opacity(.45) !important; }'", $source, 'the dragged element is still faded');
}

// The editor's wash on a table's own parts is told from the page's colour,
// and the selection puts none on them at all.
function test_designer_audit_looks_through_the_editors_wash()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	$from = strpos($source, 'var _SD_EDITOR_TINTS =');

	pg_assert_true($from !== false, 'the washes are listed');

	if ($from === false) {
		return;
	}

	$js = substr($source, $from, strpos($source, '// An editor box around an element', $from) - $from);

	pg_assert_contains(':where(:not([data-sd-self], thead, tbody, tfoot, tr, th, td)) { background:rgba(13,110,253,.02); }', $source, 'a selected cell keeps its colour');

	$node = trim((string) shell_exec('command -v node 2>/dev/null'));

	if ($node === '') {
		return;
	}

	$file = tempnam(sys_get_temp_dir(), 'pgtint');
	file_put_contents($file, $js . "\nconsole.log(JSON.stringify([_sdEditorTint([99,102,241,0.04]), _sdEditorTint([13,110,253,0.0196]), _sdEditorTint([13,110,253,1]), _sdEditorTint([33,37,41,1]), _sdEditorTint(null)]));");
	$out = json_decode((string) shell_exec('node ' . escapeshellarg($file) . ' 2>&1'), true);
	unlink($file);

	pg_assert_same(array(true, true, false, false, false), $out, 'a wash, not the page\'s own blue or dark');
}
