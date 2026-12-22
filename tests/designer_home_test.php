<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Visual Page Editor home (view_system_styles.php): which
 * design is shown large (pg_designer_home_featured_id()), how a name typed
 * into the rename box is stored (pg_designer_design_name_clean()), the head
 * row, the first visit, the tiles and the large card.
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
require_once(PG_FUNCTIONS_DIR . '/includes/designer_screen.php');

function _test_designer_home_row($id, $home)
{
	return array('style_id' => $id, 'home_count' => $home);
}

function test_designer_home_featured_is_the_only_design()
{
	pg_assert_same(7, pg_designer_home_featured_id(array(_test_designer_home_row(7, 0))), 'one design, home page or not');
	pg_assert_same(0, pg_designer_home_featured_id(array()), 'no designs');
}

function test_designer_home_featured_is_the_one_with_the_home_page()
{
	$designs = array(_test_designer_home_row(3, 0), _test_designer_home_row(5, 1), _test_designer_home_row(9, 0));
	pg_assert_same(5, pg_designer_home_featured_id($designs), 'the design the home page is in');
}

function test_designer_home_featured_is_none_without_a_single_holder()
{
	pg_assert_same(0, pg_designer_home_featured_id(array(_test_designer_home_row(3, 0), _test_designer_home_row(5, 0))), 'none holds the home page');
	pg_assert_same(0, pg_designer_home_featured_id(array(_test_designer_home_row(3, 1), _test_designer_home_row(5, 2))), 'two hold one');
}

function test_designer_home_name_clean_keeps_one_line()
{
	pg_assert_same('Kafe sitesi', pg_designer_design_name_clean("  Kafe \t\n  sitesi  "), 'spaces, tabs and line breaks become one space');
	pg_assert_same('Yaz İndirimi', pg_designer_design_name_clean("Yaz\x07\x00İndirimi"), 'control characters become a space');
	pg_assert_same('', pg_designer_design_name_clean('   '), 'only spaces');
}

function test_designer_home_name_clean_cuts_at_the_column_size()
{
	$long = str_repeat('ş', 120);
	pg_assert_same(100, mb_strlen(pg_designer_design_name_clean($long), 'UTF-8'), 'one hundred characters, not bytes');
	pg_assert_same('abc', pg_designer_design_name_clean(str_repeat(' ', 5) . 'abc'), 'leading spaces do not count');
}

function test_designer_home_name_clean_refuses_what_is_not_text()
{
	pg_assert_same('', pg_designer_design_name_clean(array('a')), 'an array');
	pg_assert_same('', pg_designer_design_name_clean(null), 'null');
	pg_assert_same('', pg_designer_design_name_clean("\xC3\x28"), 'broken UTF-8');
	pg_assert_same('12', pg_designer_design_name_clean(12), 'a number is its digits');
}

function _test_designer_home_status_row($pages, $drafts, $home)
{
	return array('page_count' => $pages, 'draft_count' => $drafts, 'home_count' => $home, 'scheduled_count' => 0);
}

// A state is words and a mark of its own shape, not a coloured badge.
function test_designer_home_status_is_words_and_a_shaped_mark()
{
	$cases = array(
		'live'  => array(_test_designer_home_status_row(3, 0, 1), 'bi-circle-fill'),
		'draft' => array(_test_designer_home_status_row(3, 3, 0), 'bi-circle"'),
		'mixed' => array(_test_designer_home_status_row(3, 1, 1), 'bi-circle-half'),
		'empty' => array(_test_designer_home_status_row(0, 0, 0), 'bi-dash-circle-dotted'),
	);
	foreach ($cases as $state => $case) {
		$html = pg_designer_list_status_cell($case[0]);
		pg_assert_true(strpos($html, 'data-state="' . $state . '"') !== false, $state . ': the state rides along for the script');
		pg_assert_true(strpos($html, 'class="sdh-state"><i class="bi ' . rtrim($case[1], '"')) !== false, $state . ': its own mark');
		pg_assert_same(0, preg_match('/\bbadge\b|theme-(success|warning|info|danger|secondary)/', $html), $state . ': no coloured badge');
		pg_assert_true(preg_match('/<\/i>[^<]+<\/span>/', $html) === 1, $state . ': the state in words');
	}
}

function test_designer_home_template_card_theme_follows_the_choice()
{
	$own = array('look' => 'organic', 'palette' => 'cocoa');
	pg_assert_same(array('look' => 'organic', 'palette' => 'cocoa'), pg_designer_template_card_theme($own, '@template', '@template'), 'the template\'s own theme');
	pg_assert_same(array('look' => 'minimal', 'palette' => 'cocoa'), pg_designer_template_card_theme($own, 'minimal', '@template'), 'another look, its own palette');
	pg_assert_same(array('look' => '', 'palette' => ''), pg_designer_template_card_theme($own, '', ''), 'plain Bootstrap');
	// A template that names no look opens in the default look; no palette named stays plain.
	pg_assert_same(array('look' => pg_design_default_look(), 'palette' => ''), pg_designer_template_card_theme(array('look' => null, 'palette' => null), '@template', '@template'), 'nothing named');
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/designer_screen.php');
	pg_assert_true(strpos($source, "' data-look=\"' . h((\$s['look'] !== null) ? (string)\$s['look'] : \$look0)") !== false, 'the card tells the script the default look when the template names none');
}

function test_designer_home_template_picture_address()
{
	$tpl = null;
	foreach (pg_design_templates() as $t) {
		if (!empty($t['builtin']) && pg_design_template_preview_pages($t)) { $tpl = $t; break; }
	}
	pg_assert_true($tpl !== null, 'a shipped template with pages');
	$src = pg_designer_template_picture_src($tpl, 'organic', 'cocoa');
	$stamp = pg_designer_template_still_stamp($tpl);
	pg_assert_true((bool) preg_match('/^[0-9a-f]{12}$/', $stamp), 'a short stamp');
	pg_assert_contains('design_preview.php?template=' . $tpl['id'] . '&still=1&v=' . $stamp . '&look=organic&palette=cocoa', $src);
	pg_assert_false(strpos($src, '&page=') !== false, 'the home page: no page key');
	// The script's twin builds the same address from the card's base.
	$base = pg_designer_template_still_address($tpl);
	pg_assert_same($src, pg_designer_template_theme_query($base, 'organic', 'cocoa'));
	pg_assert_same($base, pg_designer_template_theme_query($base, 'nope', 'file-3'), 'unknown look and file palette dropped');
	// No page a preview can show: the drawing stays.
	$empty = $tpl;
	$empty['pages'] = array();
	pg_assert_same('', pg_designer_template_picture_src($empty));
	pg_assert_same('', pg_designer_template_picture_src(null));
}

function test_designer_home_design_picture_is_the_page_edit_opens()
{
	pg_assert_contains('design_preview.php?page_id=12', pg_designer_design_picture_src(array('id' => 12, 'locked' => false)));
	pg_assert_same('', pg_designer_design_picture_src(null), 'no page to open');
	pg_assert_same('', pg_designer_design_picture_src(array('id' => 0)), 'no id');
	$d = array('style_name' => 'Kafe', 'template' => '', 'framework_bootstrap' => true, 'look' => '', 'palette' => '');
	$html = pg_designer_list_thumb($d, array('id' => 12));
	pg_assert_contains('data-pg-live-picture', $html);
	pg_assert_contains('pg-live-picture-fallback', $html);
	pg_assert_contains('sdh-blank', $html);
	$none = pg_designer_list_thumb($d, null);
	pg_assert_false(strpos($none, 'data-pg-live-picture') !== false, 'no page: the outline alone');
	pg_assert_contains('sdh-blank', $none);
}

// The New design window lists its starts in one order, in three groups; a
// start a later step adds takes its place in this list.
function test_designer_start_kinds_order()
{
	$keys = array_map(function ($k) { return $k['key']; }, pg_designer_start_kinds(true));
	pg_assert_same(array('blank', 'template', 'describe', 'canva', 'document', 'import', 'paste'), $keys, 'blank, template, Describe it, Canva, from a document, ZIP file, pasted markup');
	foreach (pg_designer_start_kinds(true, true) as $k) {
		pg_assert_true($k['title'] !== '' && $k['line'] !== '' && $k['heading'] !== '' && $k['lead'] !== '', $k['key'] . ': a title, one line, a pane title and a pane sentence');
		pg_assert_true($k['lead'] !== $k['line'], $k['key'] . ': the pane never repeats the row\'s line');
		pg_assert_same(pg_designer_start_icon($k['key']), $k['icon'], $k['key'] . ': the start\'s one icon');
		pg_assert_false(isset($k['drawing']), $k['key'] . ': no small drawing');
		pg_assert_same(false, $k['disabled'], $k['key'] . ': open while there are templates');
	}
}

function test_designer_start_kinds_groups()
{
	$groups = array();
	foreach (pg_designer_start_kinds(true, true) as $k) {
		$groups[$k['group']][] = $k['key'];
	}
	pg_assert_same(array(
		'new'  => array('blank', 'template', 'describe'),
		'tool' => array('figma', 'canva'),
		'have' => array('document', 'import', 'paste'),
	), $groups, 'Start new, From a design tool, From what you have');
}

// One icon a start: the rail, the pane's head and the home's cards.
function test_designer_start_icon()
{
	pg_assert_same(array(
		'blank' => 'bi-plus-square', 'template' => 'bi-grid-1x2', 'figma' => 'bi-vector-pen', 'canva' => 'bi-images',
		'document' => 'bi-file-earmark-text', 'import' => 'bi-file-zip', 'paste' => 'bi-code-slash',
		'sketch' => 'bi-pencil', 'describe' => 'bi-stars',
	), array_combine(
		array('blank', 'template', 'figma', 'canva', 'document', 'import', 'paste', 'sketch', 'describe'),
		array_map('pg_designer_start_icon', array('blank', 'template', 'figma', 'canva', 'document', 'import', 'paste', 'sketch', 'describe'))
	));
	pg_assert_same('', pg_designer_start_icon('nope'), 'an unknown start');
	pg_assert_same('', pg_designer_start_icon(array('blank')), 'not text');
}

// The foot's one filled button says the act of the start.
function test_designer_start_kinds_foot_words()
{
	$go = array();
	foreach (pg_designer_start_kinds(true, true) as $k) {
		$go[$k['key']] = $k['go'];
	}
	foreach (array('blank', 'import', 'paste') as $key) {
		pg_assert_same(lang('Create design'), $go[$key], $key . ': Create design');
	}
	pg_assert_same(lang('Use this template'), $go['template'], 'template: Use this template');
	foreach (array('figma', 'canva', 'document', 'describe') as $key) {
		pg_assert_same('', $go[$key], $key . ': its own words');
	}
}

function test_designer_start_kinds_template_waits_for_templates()
{
	foreach (pg_designer_start_kinds(false) as $k) {
		pg_assert_same($k['key'] === 'template', $k['disabled'], $k['key'] . ': only the template start waits for a template');
	}
}

// ?start= and a card's data-sd-start name the start the window opens on.
function test_designer_start_key_falls_back_to_blank()
{
	$kinds = pg_designer_start_kinds(true);
	pg_assert_same('import', pg_designer_start_key('import', $kinds), 'a known start');
	pg_assert_same('paste', pg_designer_start_key('paste', $kinds), 'a known start');
	pg_assert_same('canva', pg_designer_start_key('canva', $kinds), 'the Canva start');
	pg_assert_same('blank', pg_designer_start_key('figma', $kinds), 'a start not built yet');
	pg_assert_same('blank', pg_designer_start_key(array('x'), $kinds), 'not text');
	pg_assert_same('blank', pg_designer_start_key('template', pg_designer_start_kinds(false)), 'a start that waits');
}

// Where the window's main button leads for a start and a framework.
function test_designer_start_go_href()
{
	pg_assert_same('add_system_style.php?framework=bootstrap5', pg_designer_start_go_href('blank', 'bootstrap5', false), 'blank');
	pg_assert_same('add_system_style.php?framework=custom&from=pages', pg_designer_start_go_href('blank', 'custom', true), 'from the pages screen');
	pg_assert_same('add_system_style.php?framework=bootstrap5&start=import', pg_designer_start_go_href('import', 'bootstrap5', false), 'a ZIP file');
	pg_assert_same('add_system_style.php?framework=custom&start=paste', pg_designer_start_go_href('paste', 'custom', false), 'pasted markup');
	pg_assert_same('add_system_style.php?framework=bootstrap5', pg_designer_start_go_href('blank', 'tailwind', false), 'an unknown framework is Bootstrap 5');
	pg_assert_same('', pg_designer_start_go_href('template', 'bootstrap5', false), 'a template card carries its own address');
}

// The window: one tab a start in three labelled groups, each row one icon
// tile, its name and one line, each pointing at its own pane; the pane's
// head is the icon, the act and one sentence; one filled button in the foot.
function test_designer_start_window_markup()
{
	$html = pg_designer_start_window(array(), false);
	pg_assert_true(strpos($html, 'id="sdStartModal"') !== false, 'the window');
	pg_assert_same(1, preg_match_all('/role="tablist"/', $html), 'one list of starts');
	foreach (array('Start new', 'From a design tool', 'From what you have') as $label) {
		pg_assert_true(strpos($html, '>' . h(lang($label)) . '</') !== false, 'the group "' . $label . '"');
	}
	foreach (pg_designer_start_kinds(false) as $k) {
		$tab = 'id="sd-ns-tab-' . $k['key'] . '"';
		pg_assert_true(strpos($html, $tab) !== false, $k['key'] . ': its tab');
		pg_assert_true(strpos($html, 'id="sd-ns-pane-' . $k['key'] . '"') !== false, $k['key'] . ': its pane');
		pg_assert_true(preg_match('/<button[^>]*' . preg_quote($tab, '/') . '[^>]*>(.*?)<\/button>/s', $html, $m) === 1, $k['key'] . ': its row');
		pg_assert_false(strpos($m[1], '<svg') !== false, $k['key'] . ': no small drawing in its row');
		pg_assert_same(1, substr_count(str_replace('class="bi bi-chevron-right sd-ns-chev"', '', $m[1]), 'class="bi '), $k['key'] . ': one icon in its row');
		pg_assert_true(preg_match('/<i class="bi bi-chevron-right sd-ns-chev" aria-hidden="true"><\/i>$/', $m[1]) === 1, $k['key'] . ': the row ends in the narrow list\'s chevron');
		pg_assert_true(strpos($m[1], 'pg-icon-tile sd-ns-tile"><i class="bi ' . $k['icon'] . '"') !== false, $k['key'] . ': the icon as a tile');
		pg_assert_true(preg_match('/id="sd-ns-pane-' . $k['key'] . '"[^>]*>\s*<div class="sd-ns-head"><span class="pg-icon-tile sd-ns-head-tile"[^>]*><i class="bi ' . $k['icon'] . '"/', $html) === 1, $k['key'] . ': the pane\'s head opens with the same icon');
	}
	pg_assert_same(1, preg_match_all('/pg-button-fill" id="sd-ns-go"/', $html), 'one filled button in the foot');
	pg_assert_same(0, preg_match('/\bbtn btn-/', substr($html, 0, (int) strpos($html, 'id="sd-ns-pane-template"'))), 'look A buttons only');
	pg_assert_true(strpos($html, 'data-href="add_system_style.php?framework=custom&amp;start=import"') !== false, 'a framework choice carries its address');
}

// Narrow: the whole screen, the starts as a list, then the chosen pane under
// a bar with "All starts" that goes back to the list.
function test_designer_start_window_narrow()
{
	$html = pg_designer_start_window(array(), false);
	pg_assert_true(preg_match('/<dialog class="[^"]*\bmd-down:dialog-fullscreen\b[^"]*"[^>]*id="sdStartModal"/', $html) === 1, 'below 768 px the window is the whole screen');
	pg_assert_true(preg_match('/<div class="sd-ns-panes"><div class="sd-ns-back"><button type="button" class="[^"]*" id="sd-ns-back"><i class="bi bi-chevron-left" aria-hidden="true"><\/i>' . preg_quote(h(lang('All starts')), '/') . '<\/button><\/div><section class="sd-ns-pane"/', $html) === 1, '"All starts" in a bar over the panes');
	pg_assert_same(1, substr_count($html, 'id="sd-ns-back"'), 'one "All starts"');
	pg_assert_same(0, preg_match('/\bbtn btn-/', substr($html, 0, (int) strpos($html, 'id="sd-ns-pane-template"'))), 'look A buttons only');
}

// "Built on": two cards named as things, a line and three ticks each; the
// pill only on Blank's Bootstrap 5; the lock line once under the cards.
function test_designer_start_framework_cards()
{
	foreach (array('blank', 'import', 'paste') as $key) {
		$html = pg_designer_start_framework_choice($key, false);
		pg_assert_true(strpos($html, '>' . h(lang('Built on')) . '</') !== false, $key . ': the label');
		pg_assert_true(strpos($html, '<strong>' . h(lang('Bootstrap 5')) . '</strong>') !== false && strpos($html, '<strong>' . h(lang('Custom')) . '</strong>') !== false, $key . ': two cards named as things');
		pg_assert_same(6, substr_count($html, 'bi-check-lg'), $key . ': three ticks a card');
		pg_assert_same($key === 'blank' ? 1 : 0, substr_count($html, h(lang('Recommended'))), $key . ': the pill only on Blank');
		pg_assert_same(1, substr_count($html, 'bi-lock'), $key . ': one lock line');
		pg_assert_true(preg_match('/value="bootstrap5"[^>]*checked/', $html) === 1, $key . ': Bootstrap 5 comes chosen, as today');
	}
}

// Template: a press on a card chooses it; no card has a button of its own,
// the foot's "Use this template" uses the chosen one.
function test_designer_start_template_cards_have_no_button()
{
	// The gallery reads the site's looks from the database: its source is read.
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/designer_screen.php');
	$gallery = substr($source, (int) strpos($source, 'function pg_designer_template_gallery('));
	$gallery = substr($gallery, 0, (int) strpos($gallery, "\nfunction ", 10));
	pg_assert_false(strpos($gallery, 'sd-tpl-use') !== false, 'no "Use This Template" on a card');
	pg_assert_true(strpos($gallery, 'sd-tpl-card" tabindex="0" data-use="') !== false, 'a card is a stop and carries its address');
	$win = pg_designer_start_window(array(), false);
	pg_assert_true(preg_match('/id="sd-ns-pane-template"[^>]*data-go="' . preg_quote(h(lang('Use this template')), '/') . '"/', $win) === 1, 'the foot\'s words on the template start');
}

// The first visit: three starting points, each opening the New design window
// on its start; "Bring your own" opens it on the first import start.
function test_designer_home_first_starts()
{
	$starts = pg_designer_home_first_starts(pg_designer_start_kinds(true, true));
	pg_assert_same(array('blank', 'template', 'figma'), array_map(function ($s) { return $s['start']; }, $starts), 'Blank, Template, then Figma for "Bring your own"');
	pg_assert_same(array('bi-plus-square', 'bi-grid-1x2', 'bi-box-arrow-in-down'), array_map(function ($s) { return $s['icon']; }, $starts), 'the window\'s icons, and one for "Bring your own"');
	pg_assert_same(array(false, false, false), array_map(function ($s) { return $s['disabled']; }, $starts), 'all three take a press');

	$no_figma = pg_designer_home_first_starts(pg_designer_start_kinds(true, false));
	pg_assert_same('canva', $no_figma[2]['start'], 'no Figma start: the first import start listed');

	$none = pg_designer_home_first_starts(pg_designer_start_kinds(false, true));
	pg_assert_true($none[1]['disabled'], 'no templates: the Template card takes no press');
	pg_assert_same(lang('There are no templates.'), $none[1]['line'], 'and says why');
}

function test_designer_home_first_visit_markup()
{
	$html = pg_designer_home_first_visit(pg_designer_start_kinds(false, true));
	pg_assert_contains(h(lang('Start your first design')), $html);
	pg_assert_same(3, substr_count($html, 'class="pg-icon-tile sdh-first-tile"'), 'three cards, each an icon tile');
	pg_assert_true(preg_match('/<button[^>]*data-sd-start="blank"/', $html) === 1, 'Blank opens the window');
	pg_assert_true(preg_match('/<button[^>]*data-sd-start="figma"/', $html) === 1, '"Bring your own" opens it on Figma');
	pg_assert_true(preg_match('/<button[^>]*disabled[^>]*data-sd-start="template"/', $html) === 1, 'no templates: Template is disabled');
	pg_assert_same(1, substr_count($html, 'class="sdh-first-steps"'), 'the three steps as one line');
	pg_assert_false(strpos($html, '<svg') !== false, 'no drawings');
	pg_assert_same(0, preg_match('/\bbtn btn-/', $html), 'look A only');
}

// The head: "Designs" with the count and the sentence, the search from seven
// designs, then the shared components button and "New design".
function test_designer_home_head_row()
{
	$comp = '<button type="button" id="sd-comp-open"></button>';
	$many = pg_designer_home_head(7, $comp, true);
	$find = strpos($many, 'id="sdh-filter"');
	$open = strpos($many, 'id="sd-comp-open"');
	$new  = strpos($many, 'data-sd-start="blank"');
	pg_assert_true($find !== false && $open > $find && $new > $open, 'search, shared components, New design');
	pg_assert_contains('id="sdh-designs-title">' . h(lang('Designs')) . '<span class="sdh-count">7</span>', $many);
	pg_assert_contains(h(lang('A design is a set of pages that share stylesheets, scripts, fonts and a theme.')), $many);
	pg_assert_same(1, substr_count($many, 'pg-button-fill'), 'one filled button');

	$few = pg_designer_home_head(6, '', true);
	pg_assert_false(strpos($few, 'id="sdh-filter"') !== false, 'six designs: no search');

	$first = pg_designer_home_head(0, '', true);
	pg_assert_false(strpos($first, 'sdh-count') !== false, 'no design: no count');
	pg_assert_false(strpos($first, h(lang('A design is a set of pages that share stylesheets, scripts, fonts and a theme.'))) !== false, 'the sentence moves into the middle');

	pg_assert_true(preg_match('/<button[^>]*data-sd-start="blank" data-sd-narrow="list"/', $many) === 1, 'narrow, "New design" opens the list of starts');

	$reader = pg_designer_home_head(3, '', false);
	pg_assert_false(strpos($reader, 'data-sd-start') !== false, 'below designer: no New design');
}

// The shared components button: its words in a label span, so narrow it is
// its icon with the words as its tooltip.
function test_designer_home_comp_button()
{
	$label = h(lang('Shared components and system widgets'));
	$html = pg_designer_home_comp_button(117);
	pg_assert_true(strpos($html, 'id="sd-comp-open"') !== false && strpos($html, 'data-bs-target="#sd-comp-offcanvas"') !== false, 'it opens the drawer');
	pg_assert_true(strpos($html, 'class="pg-button pg-button-ghost sdh-comp"') !== false, 'a ghost button');
	pg_assert_true(strpos($html, ' title="' . $label . '"') !== false, 'the words as its tooltip');
	pg_assert_true(strpos($html, '<i class="bi bi-puzzle" aria-hidden="true"></i><span class="pg-btn-label sdh-comp-label">' . $label . ' <span class="sdh-count" id="sd-comp-total">117</span></span>') !== false, 'the icon, then the words and the count in the label');
}

function _test_designer_home_card_row($pages, $drafts)
{
	if (!defined('PATH')) define('PATH', '/');
	if (!defined('HOSTNAME')) define('HOSTNAME', 'example.com');
	return array(
		'style_id' => 4, 'style_name' => 'Kafe', 'page_count' => $pages, 'draft_count' => $drafts, 'home_count' => 0,
		'scheduled_count' => 0, 'template' => '', 'framework_bootstrap' => true, 'framework_label' => 'Bootstrap 5',
		'look' => '', 'palette' => '', 'theme_name' => '', 'last_modified_timestamp' => time() - 60,
		'last_modified_username' => 'ada',
	);
}

function _test_designer_home_page($id, $name)
{
	return array('id' => $id, 'name' => $name, 'home' => false, 'draft' => false, 'locked' => false);
}

// A tile: the picture, the name with its menu button, one line of state,
// page count and time. An empty design says so in the picture's place.
function test_designer_home_tile_has_one_line()
{
	$tile = pg_designer_home_design_card(_test_designer_home_card_row(2, 2), array(_test_designer_home_page(8, 'a'), _test_designer_home_page(9, 'b')), array('folders' => 0));
	pg_assert_same(1, substr_count($tile, 'class="sdh-tile-line"'), 'one line under the name');
	pg_assert_true(preg_match('/class="sdh-tile-line">\s*<div class="sdh-status"/', $tile) === 1, 'the line starts with the state');
	pg_assert_contains('sdh-browser', $tile);

	$empty = pg_designer_home_design_card(_test_designer_home_card_row(0, 0), array(), array('folders' => 0));
	pg_assert_contains('class="sdh-nopic"', $empty);
	pg_assert_contains(h(lang('No pages yet')), $empty);
	pg_assert_false(strpos($empty, 'sdh-browser-bar') !== false, 'no empty frame');
}

// The large card: four facts in one row, one row of page chips, today's
// buttons with Edit filled.
function test_designer_home_large_card()
{
	$pages = array();
	for ($i = 1; $i <= 20; $i++) $pages[] = _test_designer_home_page($i, 'p' . $i);
	$card = pg_designer_home_design_card(_test_designer_home_card_row(20, 0), $pages, array('featured' => true, 'can_change' => true, 'can_draft' => true, 'folders' => 0));
	pg_assert_same(4, substr_count($card, 'class="sdh-fact"'), 'four facts');
	pg_assert_contains('<small>' . h(lang('Template')) . '</small>', $card);
	pg_assert_contains('sdh-pages is-folded is-row', $card);
	pg_assert_same(1, substr_count($card, 'pg-button pg-button-sm pg-button-fill'), 'Edit is the one filled button');
	pg_assert_contains('>' . h(lang('Add page')) . '<', $card);
	pg_assert_same(0, preg_match('/\bbtn btn-/', $card), 'look A buttons only');
}

// The styles listed as designs (the home and the design chooser): every
// style the Page Design Studio made, and a classic style only while one of
// its pages with its own tree is outside the Recycle Bin.
function test_designer_listed_style_sql_leaves_out_binned_tree_pages()
{
	$own_tree = "EXISTS (SELECT 1 FROM page p2 WHERE p2.page_style = style.style_id AND p2.page_tree_json IS NOT NULL AND p2.page_tree_json <> ''";
	pg_assert_same("(style.style_layout = 'visual_designer' OR " . $own_tree . " AND p2.page_folder NOT IN (4,6)))", pg_designer_listed_style_sql_for(true, array(4, '6')), 'a page in a bin folder does not list its classic style');
	pg_assert_same("(style.style_layout = 'visual_designer' OR " . $own_tree . "))", pg_designer_listed_style_sql_for(true, array()), 'no Recycle Bin: no folder filter');
	pg_assert_same("(style.style_layout = 'visual_designer')", pg_designer_listed_style_sql_for(false, array(4)), 'before pages carry trees: made designs only');
}

// The source of one function of a file under pinegrap/, up to the next one.
function _test_designer_home_function_body($file, $fn)
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . $file);
	$body = substr($source, (int) strpos($source, 'function ' . $fn . '('));
	return substr($body, 0, (int) strpos($body, "\nfunction ", 10));
}

// The home's list and the design chooser read the one condition.
function test_designer_list_and_targets_share_the_listed_style_sql()
{
	foreach (array('/includes/designer_screen.php' => 'pg_designer_list_designs', '/includes/fn/designer.php' => 'pg_designer_design_targets') as $file => $fn) {
		$body = _test_designer_home_function_body($file, $fn);
		pg_assert_contains('pg_designer_listed_style_sql()', $body);
		pg_assert_false(strpos($body, 'p2.page_tree_json') !== false, $fn . ' builds no condition of its own');
	}
}

// The external API's design list (GET /design/designs) and the designs a
// page can be added to (POST /design/pages) read the same condition, so a
// classic style whose tree pages are all in the Recycle Bin is neither
// listed nor taken.
function test_designer_api_designs_share_the_listed_style_sql()
{
	foreach (array('api_design_designs_list', 'api_design_pages_create') as $fn) {
		$body = _test_designer_home_function_body('/includes/api/resources/design.php', $fn);
		pg_assert_true(strlen($body) > 0, $fn . ' is found');
		pg_assert_true(strpos($body, 'pg_designer_listed_style_sql()') !== false, $fn . ' reads the shared condition');
		pg_assert_false(strpos($body, 'page_tree_json') !== false, $fn . ' builds no condition of its own');
	}
}

// The theme the templates open in: one row ("Theme", "each template in its
// own", "Change") over a closed picker whose data the script mounts; the
// row's dots are the first three ready themes' main colours.
function test_designer_template_theme_row()
{
	$html = pg_designer_template_theme_picker();
	pg_assert_contains('id="sd-tpl-theme-change" aria-expanded="false" aria-controls="sd-tpl-theme-picker">' . h(lang('Change')) . '</button>', $html);
	pg_assert_contains('id="sd-tpl-theme-name">' . h(lang('each template in its own')) . '</span>', $html);
	pg_assert_contains('id="sd-tpl-theme-picker" hidden', $html, 'the picker starts closed');
	pg_assert_contains('pg_theme_picker.min.js', $html);
	pg_assert_contains('pg_theme_picker.min.css', $html);
	pg_assert_false(strpos($html, 'sd_tpl_look') !== false, 'no look chips');
	pg_assert_false(strpos($html, 'sd_tpl_palette') !== false, 'no palette dots');
	pg_assert_true(preg_match('~<script type="application/json" id="sd-tpl-theme-data">(.*?)</script>~s', $html, $m) === 1, 'the picker\'s data');
	$data = json_decode($m[1], true);
	pg_assert_same(12, count($data['catalog']['pairs']), 'the twelve ready themes');
	pg_assert_same(lang('Ready themes'), $data['texts']['otherReady'], 'nothing is made for one template here');
	pg_assert_same(lang('Each template in its own theme'), $data['words']['first']);
	pg_assert_same(array(), $data['catalog']['customPalettes'], 'one\'s own palettes are chosen in the editor');

	$catalog = pg_design_theme_builtin_catalog();
	$pals = array();
	foreach ($catalog['palettes'] as $p) $pals[$p['key']] = $p['primary'];
	$want = '';
	foreach (array_slice($catalog['pairs'], 0, 3) as $pair) $want .= '<i style="background:' . h($pals[$pair['palette']]) . '"></i>';
	pg_assert_same($want, pg_designer_template_theme_dots($catalog));
	pg_assert_same('', pg_designer_template_theme_dots(array()), 'no catalogue, no dots');
}

// A classic style listed as a design carries data-classic: its menu leaves
// out Rename, Turn into a template and Delete, which the server refuses for
// a style that is not a visual design. A visual design carries none.
function test_designer_home_card_marks_a_classic_style()
{
	$row = _test_designer_home_card_row(2, 0);
	$row['style_layout'] = 'visual_designer';
	$pages = array(_test_designer_home_page(8, 'a'));
	pg_assert_false(strpos(pg_designer_home_design_card($row, $pages, array('folders' => 0)), 'data-classic') !== false, 'a visual design');

	$row['style_layout'] = 'two_column';
	pg_assert_contains(' data-classic="1"', pg_designer_home_design_card($row, $pages, array('folders' => 0)), 'a tile');
	pg_assert_contains(' data-classic="1"', pg_designer_home_design_card($row, $pages, array('featured' => true, 'folders' => 0)), 'the large card');

	$list = (string)pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/designer_screen.php');
	pg_assert_contains('style.style_layout', $list, 'the list reads the layout');
}

// design_preview.php answers a design page with five minutes of browser
// cache: the picture's address carries the page's and the design's last
// change, so a page saved or put on the site is drawn anew on the home.
function test_designer_home_design_picture_address_changes_with_the_page()
{
	$a = pg_designer_design_picture_src(array('id' => 12, 'stamp' => 1700000000), array('last_modified_timestamp' => 1690000000));
	$b = pg_designer_design_picture_src(array('id' => 12, 'stamp' => 1700000500), array('last_modified_timestamp' => 1690000000));
	$c = pg_designer_design_picture_src(array('id' => 12, 'stamp' => 1700000000), array('last_modified_timestamp' => 1690000900));
	pg_assert_contains('design_preview.php?page_id=12&v=', $a);
	pg_assert_true($a !== $b, 'the page saved');
	pg_assert_true($a !== $c, 'the design saved');
	pg_assert_contains('design_preview.php?page_id=12', pg_designer_design_picture_src(array('id' => 12)), 'no stamp known: the plain address');
}
