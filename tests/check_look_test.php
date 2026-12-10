<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests of tools/look_rules.php, what tools/check_look.php counts: font
 * sizes and weights off look A's type scale and colour literals outside the
 * tokens, with custom properties and the look's own blocks left out.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(dirname(__DIR__) . '/tools/look_rules.php');

function test_look_sizes_on_and_off_the_scale()
{
	foreach (array('14px', '0.875rem', '.75rem', '24px', '1.5rem', '1em', '90%', 'small', 'var(--pg-text-2)', 'inherit', '13px !important') as $value) {
		pg_assert_false(pg_look_size_off_scale($value), $value . ' passes');
	}
	foreach (array('16px', '1rem', '1.1rem', '10px', '18px', '10pt') as $value) {
		pg_assert_true(pg_look_size_off_scale($value), $value . ' is off the scale');
	}
}

function test_look_weights_on_and_off_the_scale()
{
	foreach (array('400', '500', '550', '650', 'normal', 'var(--pg-weight-title)', 'inherit') as $value) {
		pg_assert_false(pg_look_weight_off_scale($value), $value . ' passes');
	}
	foreach (array('600', '700', 'bold', 'bolder', '300') as $value) {
		pg_assert_true(pg_look_weight_off_scale($value), $value . ' is off the scale');
	}
}

function test_look_colour_literals_are_counted()
{
	pg_assert_same(0, pg_look_colour_literals('var(--pg-fg-2)'), 'a token');
	pg_assert_same(0, pg_look_colour_literals('color-mix(in srgb, var(--pg-primary) 12%, transparent)'), 'a mix of a token');
	pg_assert_same(1, pg_look_colour_literals('#fff'), 'hex');
	pg_assert_same(2, pg_look_colour_literals('0 1px 2px rgba(0, 0, 0, .2), 0 0 0 1px white'), 'rgba and white');
	pg_assert_same(0, pg_look_colour_literals('url(#clip)'), 'a fragment that is not hex');
}

function test_look_counts_skip_tokens_comments_and_the_look_blocks()
{
	$css = ":root { --pg-x: #123456; }\n"
		. "/* color: #000; font-size: 18px */\n"
		. "a:hover { color: #ff0000; font-size: 18px; font-weight: 700; }\n"
		. "@media (min-width: 1px) { .b { font-weight: 550; font-size: 13px; color: var(--pg-fg-2); } }\n"
		. "/* ==========\n   Look A: recipes.\n   ========== */\n"
		. ".pg-x { color: #fff; font-size: 10px; font-weight: 800; }\n"
		. "/* ==========\n   Another block.\n   ========== */\n"
		. ".c { background: rgb(1, 2, 3); }\n";

	pg_assert_same(array('size' => 1, 'weight' => 1, 'colour' => 2), pg_look_counts($css), 'one size, one weight, two colours outside the look block');
}

function test_look_baseline_lists_every_stylesheet()
{
	$baseline = json_decode((string) file_get_contents(dirname(__DIR__) . '/tools/check_look_baseline.json'), true);

	foreach (pg_look_stylesheets() as $path) {
		pg_assert_true(isset($baseline[$path]['size'], $baseline[$path]['weight'], $baseline[$path]['colour']), $path . ' has a baseline');
	}
}

function test_look_markup_counts_old_buttons_and_tabs()
{
	$php = "<?php\n"
		. "// a btn btn-primary in a comment\n"
		. "echo '<button class=\"btn btn-sm btn-outline\">A</button><a class=\"btn btn-link\">B</a>';\n"
		. "echo '<ul class=\"nav nav-tabs\"></ul><ul class=\"nav nav-pills\"></ul><ul class=\"nav nav-underline\"></ul>';\n"
		. "echo '<span class=\"pg-button pg-seg nav-tabs-x my-btn btn-x\"></span>';\n";
	pg_assert_same(array('button' => 2, 'tabs' => 3), pg_look_markup_counts($php, 'php'), 'two buttons and three tab strips, the comment and lookalikes left out');

	$js = "/* btn btn-primary */\n"
		. "  // nav-tabs\n"
		. "var a = '<button class=\"btn btn-danger\">x</button>'; // see https://example.com\n"
		. "$('.nav-tabs').show();\n";
	pg_assert_same(array('button' => 1, 'tabs' => 1), pg_look_markup_counts($js, 'js'), 'JavaScript comments left out, a selector counted');

	$site = "<?php\necho '<a class=\"btn btn-primary\">panel</a>';\n";
	$from = strlen($site);
	$site .= "echo '<a class=\"btn btn-primary\">site</a>';\n";
	pg_assert_same(array('button' => 1, 'tabs' => 0), pg_look_markup_counts($site, 'php', array(array($from, strlen($site)))), 'a site-output range is not counted');
}

function test_look_markup_files_are_panel_sources_only()
{
	pg_assert_true(pg_look_markup_file('api_settings.php', 'panel'), 'a panel screen');
	pg_assert_true(pg_look_markup_file('assets/js/workspace.js', 'panel'), 'a script source');
	pg_assert_false(pg_look_markup_file('assets/js/workspace.min.js', 'panel'), 'a bundle');
	pg_assert_false(pg_look_markup_file('assets/js/style_designer_panels.js', 'panel'), 'the visual designer');
	pg_assert_false(pg_look_markup_file('assets/lib/x/y.js', 'panel'), 'a library');
	pg_assert_false(pg_look_markup_file('assets/css/backend.src.css', 'panel'), 'a stylesheet');
	pg_assert_false(pg_look_markup_file('includes/design_templates/x/parts.php', 'site'), 'site output');
	pg_assert_false(pg_look_markup_file('liveform.class.php', 'shared'), 'a file shared with the site');
}

function test_look_markup_counts_old_fields_in_workspace_files()
{
	$js = "/* formRow('x', input) form-control */\n"
		. "function formRow(label, control, help) {\n"
		. "  return '<label class=\"form-label\">' + label + '</label>' + control + '<div class=\"form-text\">' + help + '</div>';\n"
		. "}\n"
		. "var a = formRow('Name', '<input class=\"form-control form-control-sm\">');\n"
		. "var b = h.formRow('Mail', '<select class=\"form-select\"></select>');\n"
		. "var c = '<span class=\"pg-form-control form-labels myformRow(\"></span>';\n";
	pg_assert_same(array('button' => 0, 'tabs' => 0, 'field' => 3), pg_look_markup_counts($js, 'js', array(), 'assets/js/workspace_mail.js'), 'three field classes; formRow( calls (built from the form parts), comments and lookalikes left out');

	$php = "<?php\necho '<input class=\"form-control\"><label class=\"form-label\">';\n";
	pg_assert_same(array('button' => 0, 'tabs' => 0, 'field' => 2), pg_look_markup_counts($php, 'php', array(), 'includes/workspace/notes.php'), 'a Workspace PHP file is counted');
	pg_assert_same(array('button' => 0, 'tabs' => 0), pg_look_markup_counts($php, 'php', array(), 'api_settings.php'), 'outside the Workspace fields are not counted');
	pg_assert_same(array('button' => 0, 'tabs' => 0), pg_look_markup_counts($php, 'php'), 'no path, no field count');
}

function test_look_bar_count_counts_each_kind_of_bar()
{
	$cases = array(
		'.a { border-left: 3px solid var(--pg-primary); }' => 'border-left in a token',
		'.a { border-inline-start: .25rem solid var(--pg-warning-ink); }' => 'border-inline-start in rem',
		'.a { border-left: 2px solid #f00; }' => 'a literal colour',
		'.a { border-left: 3px solid; }' => 'no colour: currentColor',
		'.a { border-left: 3px solid rgb(var(--ws-accent-rgb)); }' => 'rgb() of a token',
		'.a { border-left-width: 4px; border-left-color: var(--pg-danger); }' => 'the -width with a colour',
		'.a { border-inline-start-width: 2px; border-inline-start-color: var(--pg-accent); }' => 'the inline-start -width with a colour',
		'.a.is-late { border-left-color: var(--pg-warning); }' => 'a state recolouring a bar set elsewhere',
		'.a { box-shadow: inset 3px 0 0 var(--pg-accent); }' => 'an inset shadow',
		'.a { box-shadow: inset 2px 0 0 0 var(--pg-danger) !important; }' => 'an inset shadow with a spread of 0',
		'.a { box-shadow: inset 3px 0 0 var(--pg-accent), var(--pg-thumb-shadow); }' => 'an inset shadow among others',
		'@media (min-width: 768px) { .a { border-left: 3px solid var(--pg-primary); } }' => 'inside @media',
		'@keyframes f { 0% { box-shadow: inset 3px 0 0 var(--ws-accent); } }' => 'a keyframe',
		'/* ==========\n   Look A: x.\n   ========== */\n.a { border-left: 3px solid var(--pg-primary); }' => 'inside a look block',
	);

	foreach ($cases as $css => $what) {
		pg_assert_same(1, pg_look_bar_count($css), $what . ' is a bar');
	}

	pg_assert_same(2, pg_look_bar_count('.a { border-left: 3px solid var(--pg-primary); box-shadow: inset 3px 0 0 var(--pg-danger); }'), 'a border and a shadow in one rule are two bars');
}

function test_look_bar_count_leaves_what_is_not_a_bar()
{
	$cases = array(
		'.a { border-left: 1px solid var(--pg-primary); }' => 'a 1 px hairline',
		'.a { border-left: 1.5px solid var(--pg-primary); }' => 'under 2 px',
		'.a { border-left: var(--pg-border-width) solid var(--pg-accent); }' => 'a width the check cannot read',
		'.ws-quote { border-left: 3px solid var(--pg-border-color); }' => 'a quotation\'s line in the border colour',
		'.a { border-inline-start: 2px solid color-mix(in srgb, var(--pg-border-color) 70%, transparent); }' => 'a mix of the border colour',
		'.a { border-left: 2px solid var(--pg-field-line); }' => 'a line token',
		'.sd-pc-answers { border-left: 2px solid var(--sd-border-strong); }' => 'a reply thread\'s line in the designer\'s border colour',
		'.sd-sp-bps { border-left: 2px solid var(--sd-panel-border); }' => 'a nested list\'s guide in the designer\'s panel border',
		'.a { border-left: 2px solid var(--pg-bg-body); }' => 'a gap in the surface colour',
		'.pgie-x { border-left: 2px dashed var(--pgie-surface); }' => 'a gap in the image editor\'s surface',
		'.a { border-left: .3em solid transparent; }' => 'a transparent edge kept for a hover',
		'.a { border-left: 3px none var(--pg-primary); }' => 'border style none',
		'.ws-tab-drop-before { box-shadow: inset 2px 0 0 var(--ws-accent); }' => 'a drop line',
		'.is-dragging .a { border-left: 2px solid var(--pg-primary); }' => 'a drag',
		'.a { border-left-color: currentColor; }' => 'a recolour that is not a token',
		'.a { border-left-color: rgba(0, 0, 0, .18); }' => 'a literal recolour of a hairline',
		'.a { border-left: 0; }' => 'no edge',
		'.a { box-shadow: inset 1px 0 0 var(--pg-accent); }' => 'a 1 px inset shadow',
		'.a { box-shadow: inset -3px 0 0 var(--pg-accent); }' => 'an inset shadow on the right edge',
		'.a { box-shadow: inset 0 0 0 1px var(--pg-accent); }' => 'a frame on all four sides',
		'.a { box-shadow: inset 3px 0 6px var(--pg-accent); }' => 'a blurred inset shadow',
		'.a { box-shadow: 3px 0 0 var(--pg-accent); }' => 'an outer shadow',
		'.a { border-top: 3px solid var(--pg-primary); }' => 'another edge',
		'/* .a { border-left: 3px solid var(--pg-primary); } */' => 'a comment',
	);

	foreach ($cases as $css => $what) {
		pg_assert_same(0, pg_look_bar_count($css), $what . ' is not a bar');
	}
}

function test_look_bar_selectors_name_each_bar()
{
	$css = ".a { color: red; }\n.b,\n.c { border-left: 3px solid var(--pg-primary); }\n@media (max-width: 1px) { .d { box-shadow: inset 2px 0 0 var(--pg-danger); } }\n";

	pg_assert_same(array('.b, .c', '.d'), pg_look_bar_selectors($css), 'each bar by its selector');
}

function test_look_bar_baseline_lists_every_bar_stylesheet()
{
	$baseline = json_decode((string) file_get_contents(dirname(__DIR__) . '/tools/check_look_baseline.json'), true);

	foreach (pg_look_bar_stylesheets() as $path) {
		pg_assert_true(isset($baseline[$path]['bar']), $path . ' has a bar baseline');
	}
	pg_assert_true(in_array('assets/css/style_designer.css', pg_look_bar_stylesheets(), true), 'the designer\'s own screens are counted');
}
