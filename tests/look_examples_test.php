<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The Design examples screen (design_examples.php): every class it names is
 * a rule of the stylesheet and appears in its own live example, both panes
 * keep their field ids apart, the patterns draw the screens they come from
 * (the folded settings pane, the connect row, a list's empty state, the
 * parts of the e-mail settings drawing), the
 * screen is for the Designer role and above, and System tools links it under
 * the same gate.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PATH')) {
	define('PATH', '/');
}

if (!defined('SOFTWARE_DIRECTORY')) {
	define('SOFTWARE_DIRECTORY', 'pinegrap');
}

require_once(__DIR__ . '/helpers/source_reader.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/look_examples.php');
require_once(dirname(__DIR__) . '/tools/look_rules.php');

function test_look_examples_classes_are_rules_and_drawn()
{
	$css = (string) pg_test_css_bundle_text('assets/css/backend.min.css');
	$sections = pg_look_examples('light');

	pg_assert_true(count($sections) >= 7, 'type, buttons, choice, tiles, fields, cards, rows');
	pg_assert_true(count(pg_look_examples_patterns('light')) >= 3, 'settings pane, connect row, empty list');

	foreach (array_merge($sections, pg_look_examples_patterns('light')) as $section) {
		pg_assert_true(count($section['classes']) > 0, $section['id'] . ' names its classes');

		foreach ($section['classes'] as $name) {
			if ($name[0] === '.') {
				pg_assert_true(preg_match('/' . preg_quote($name, '/') . '(?![a-z0-9-])/', $css) === 1, $name . ' is a rule of backend.src.css');
				pg_assert_true(preg_match('/class="[^"]*\b' . preg_quote(substr($name, 1), '/') . '\b/', $section['html']) === 1, $name . ' is drawn in ' . $section['id']);
			} else {
				pg_assert_contains($name, $section['html'], $name . ' is used in ' . $section['id']);
			}
		}
	}
}

function test_look_examples_drawer_opens_both_shapes()
{
	foreach (array('light', 'dark', 'phone') as $pane) {
		$drawer = array_column(pg_look_examples($pane), 'html', 'id')['drawer'];

		foreach (array('end', 'bottom') as $shape) {
			$id = $pane . '_look_drawer_' . $shape;
			pg_assert_contains('<dialog class="drawer drawer-' . $shape, $drawer, $pane . ': a real drawer from the ' . $shape);
			pg_assert_contains('id="' . $id . '"', $drawer, $pane . ': its id');
			pg_assert_contains('data-bs-toggle="drawer" data-bs-target="#' . $id . '"', $drawer, $pane . ': a button opens it');
		}

		pg_assert_true(substr_count($drawer, 'data-bs-dismiss="drawer"') >= 4, $pane . ': the close button and the foot close each drawer');
		pg_assert_true(strpos($drawer, 'style=') === false, $pane . ': no inline width, the default draws it');
	}
}

function test_look_examples_panes_keep_ids_apart()
{
	$light = pg_look_examples_pane('light');
	$dark = pg_look_examples_pane('dark');

	pg_assert_contains('data-bs-theme="light"', $light, 'the light pane');
	pg_assert_contains('data-bs-theme="dark"', $dark, 'the dark pane');
	preg_match_all('/\sid="([^"]+)"/', $light . $dark, $ids);
	pg_assert_same(count($ids[1]), count(array_unique($ids[1])), 'no id twice on the page');
	pg_assert_contains('data-bs-theme="light"', pg_look_examples_pane('nonsense'), 'anything else is light');
	pg_assert_contains('id="pg_look_light_patterns"', $light, 'the patterns group under the parts');
	pg_assert_true(strpos($light, 'id="pg_look_light_patterns"') > strpos($light, 'id="pg_look_light_rows"'), 'after the last part');
	pg_assert_true(count(pg_look_examples_not_done()) === 2, 'what is not a recipe yet, and what is not drawn');
}

function test_look_examples_settings_pane_pattern()
{
	$patterns = array_column(pg_look_examples_patterns('dark'), 'html', 'id');

	pg_assert_true(isset($patterns['pattern-settings']), 'the settings pane');
	$html = $patterns['pattern-settings'];

	pg_assert_contains('class="pg-sm-heading"', $html, 'the purpose line under the pane title');
	pg_assert_same(2, substr_count($html, 'data-pg-folds'), 'a list of folded rows a group, drawn by pg_settings_fold_groups()');
	pg_assert_same(2, substr_count($html, '<div class="pg-group-label"'), 'each under its label');
	pg_assert_true(substr_count($html, 'class="pg-set-fold-item') >= 3, 'a row a part');
	pg_assert_same(1, substr_count($html, 'pg-set-fold-item is-open'), 'one row open');
	pg_assert_same(substr_count($html, 'class="pg-set-fold-item'), substr_count($html, 'pg-set-fold-chevron'), 'each row its chevron');
	pg_assert_contains('id="pg-fold-dark-', $html, 'the pane\'s theme keeps the row ids apart');
	pg_assert_true(preg_match('/pg-set-fold-item is-open"[^>]*data-pg-fold-attention/', $html) === 1, 'the row that needs attention is the open one');
	pg_assert_true(substr_count($html, 'class="ws-agset-row') >= 2, 'the open row lists its things as rows');
	pg_assert_same(substr_count($html, 'class="ws-agset-row'), substr_count($html, 'ws-agset-edit"'), 'one action a row');
	pg_assert_same(substr_count($html, 'class="ws-agset-row'), substr_count($html, 'class="pg-pill ws-agset-state'), 'and one state pill');
	pg_assert_same(0, substr_count($html, 'pg-button-fill'), 'the settings window\'s Save is the one filled button');
	pg_assert_same(1, preg_match_all('/class="pg-button pg-button-quiet pg-button-sm"[^>]*data-ws-assistants-add><i class="bi bi-plus-lg" aria-hidden="true"><\/i>' . preg_quote(h(lang('Add')), '/') . '</', $html), 'one Add, quiet with its plus');
}

function test_look_examples_connect_row_and_empty_list()
{
	$patterns = array_column(pg_look_examples_patterns('light'), 'html', 'id');

	pg_assert_true(isset($patterns['pattern-connect']), 'the connect row');
	$html = $patterns['pattern-connect'];

	pg_assert_same(3, substr_count($html, 'pg-card-inner-row connections-row'), 'connected, a sign-in missing, not connected');
	pg_assert_contains('<span class="pg-pill pg-tone-teal">' . h(lang('Connected')) . '</span>', $html, 'connected');
	pg_assert_contains('<span class="pg-pill pg-tone-amber">' . h(lang('Needs attention')) . '</span>', $html, 'a sign-in missing');
	pg_assert_contains('<span class="pg-pill pg-tone-gray">' . h(lang('Not connected')) . '</span>', $html, 'not connected');
	pg_assert_true(preg_match('/' . preg_quote(h(lang('Not connected')), '/') . '<\/span>\s*<span class="pg-button pg-button-sm pg-button-quiet">' . preg_quote(h(lang('Connect')), '/') . '</', $html) === 1, 'not connected is followed by the button that connects');

	pg_assert_true(isset($patterns['pattern-empty']), 'a list\'s empty state');
	pg_assert_contains('class="ws-empty', $patterns['pattern-empty'], 'the settings list\'s empty state');
}

function test_look_examples_starting_point_window()
{
	$patterns = array_column(pg_look_examples_patterns('dark'), 'html', 'id');

	pg_assert_true(isset($patterns['pattern-start']), 'the starting-point window');
	$html = $patterns['pattern-start'];

	pg_assert_same(4, substr_count($html, 'class="pg-card overflow-hidden d-flex flex-column" style="max-width:760px"'), 'three steps, the last one for an agent too, each in the standing frame at the window\'s width');
	pg_assert_same(4, substr_count($html, 'class="stepper pg-steps"'), 'each with the look\'s Step line');
	pg_assert_same(4, substr_count($html, 'aria-current="step"'), 'one current step a frame');
	pg_assert_same(5, substr_count($html, 'stepper-item is-done'), 'step 2 has one finished step, step 3 two');
	pg_assert_same(count(api_app_templates(array(), array(), array())), substr_count($html, 'form-field form-field-card'), 'a card a starting point of Application Access');
	pg_assert_same(1, substr_count($html, '<div class="pg-start">'), 'the cards in the recipe\'s grid');
	pg_assert_contains('<span class="pg-pill pg-tone-teal">' . h(lang('Set up already')) . '</span>', $html, 'a card that opens what is there says so');
	pg_assert_contains('<details class="pg-start-advanced">', $html, 'what few people change is folded');
	pg_assert_true(strpos($html, '<details class="pg-start-advanced" open') === false, 'and closed');
	pg_assert_same(5, substr_count($html, 'pg-button pg-button-fill'), 'one filled button a step, and Copy of the token');
	pg_assert_contains('data-agent-setup="dark_look_agent"', $html, 'an agent\'s set-up, drawn by its own function');
	pg_assert_true(strpos($html, 'PINEGRAP_TOKEN</code>') < strpos($html, h(lang('If you need the key and the secret apart'))), 'the token before the pair');
	pg_assert_same(0, substr_count($html, 'class="drawer-'), 'nothing of the sheet it was');
	pg_assert_contains('id="dark_look_start_signin"', $html, 'the pane\'s theme keeps the ids apart');
	pg_assert_contains('name="dark_look_start"', $html, 'and the radio group');

	$css = (string) pg_test_css_bundle_text('assets/css/backend.min.css');
	pg_assert_contains('Look A: starting-point cards.', $css, 'the recipe in its own block');
	pg_assert_same(4, substr_count($html, 'class="dialog-header p-5 d-block"'), 'the window\'s head');
	pg_assert_same(4, substr_count($html, 'class="dialog-body p-5"'), 'the body\'s 16 px');
}

function test_look_examples_form_drawer()
{
	$patterns = array_column(pg_look_examples_patterns('dark'), 'html', 'id');

	pg_assert_true(isset($patterns['pattern-form']), 'the form drawer');
	$html = $patterns['pattern-form'];

	pg_assert_same(1, substr_count($html, 'class="pg-card overflow-hidden d-flex flex-column" style="max-width:760px"'), 'one drawer in the standing frame');
	pg_assert_same(1, substr_count($html, 'class="drawer-header p-5 pb-1 d-block"'), 'the head as the sheet measures it');
	pg_assert_same(1, substr_count($html, '<div class="pg-seg pg-list-seg" role="tablist">'), 'the tabs as the segmented control');
	pg_assert_same(5, substr_count($html, 'role="tab"'), 'Overview, Connect, Permissions, Events, Logs');
	pg_assert_same(1, substr_count($html, 'aria-selected="true"'), 'one tab chosen');
	pg_assert_contains('aria-labelledby="dark_look_form_tab"', $html, 'its pane named by the chosen tab');
	foreach (array('Details', 'Summary', 'Danger') as $label) {
		pg_assert_contains('>' . h(lang($label)) . '</div>', $html, 'the group ' . $label . ' under its label');
	}
	pg_assert_true(strpos($html, '>' . h(lang('Danger')) . '<') > strpos($html, '>' . h(lang('Summary')) . '<'), 'the danger group last');
	pg_assert_same(1, substr_count($html, 'class="pg-set-fold-item"'), 'Advanced folded, and closed');
	pg_assert_same(0, substr_count($html, 'pg-set-fold-item is-open'), 'nothing open');
	pg_assert_contains('id="pg-fold-dark-look-form-advanced"', $html, 'the pane\'s theme keeps the fold ids apart');
	pg_assert_same(1, substr_count($html, 'pg-button pg-button-fill'), 'Save is the one filled button');
	pg_assert_true(strpos($html, h(lang('Cancel')) . '</button><button type="button" class="pg-button pg-button-fill">' . h(lang('Save'))) !== false, 'Cancel quiet before Save in the foot');
	pg_assert_same(2, substr_count($html, 'pg-button pg-button-danger pg-button-sm'), 'Delete, and the confirm\'s Yes, delete');
	pg_assert_contains('>' . h(lang('Yes, delete')) . '</button>', $html, 'the confirm it opens');
}

function test_look_examples_form_window()
{
	$patterns = array_column(pg_look_examples_patterns('dark'), 'html', 'id');

	pg_assert_true(isset($patterns['pattern-form-window']), 'the form window');
	$html = $patterns['pattern-form-window'];

	pg_assert_same(1, substr_count($html, 'style="max-width:980px"'), 'one window at #api_window\'s width');
	pg_assert_same(5, substr_count($html, 'role="tab"'), 'General, Permissions, Events, Connect, Logs');
	pg_assert_same(1, substr_count($html, '<span class="visually-hidden">' . h(lang('Unsaved changes'))), 'one tab with a change, said to a screen reader');
	pg_assert_contains('aria-labelledby="dark_look_window_tab"', $html, 'its pane named by the chosen tab');
	pg_assert_same(1, substr_count($html, 'pg-button pg-button-fill'), 'Save is the one filled button');
	pg_assert_same(
		pg_look_examples_form_body('x'),
		str_replace(array('dark_look_window', 'dark-look-window'), 'x', pg_look_examples_form_body('dark_look_window')),
		'the drawer and the window draw one body'
	);
	pg_assert_contains(pg_look_examples_form_body('dark_look_window'), $html, 'the window holds it');
	pg_assert_contains(pg_look_examples_form_body('dark_look_form'), $patterns['pattern-form'], 'and so does the drawer');
}

function test_look_examples_numbered_steps_drawer()
{
	$patterns = array_column(pg_look_examples_patterns('light'), 'html', 'id');

	pg_assert_true(isset($patterns['pattern-steps']), 'the numbered steps drawer');
	$html = $patterns['pattern-steps'];

	pg_assert_same(1, substr_count($html, '<ol class="stepper pg-stepper-cards ws-claude-setup-steps">'), 'the steps as the stepper, numbered by it');
	pg_assert_true(substr_count($html, 'stepper-item active ws-claude-step') >= 3, 'Claude\'s own set-up steps');
	pg_assert_true(preg_match('/<li[^>]*>\s*<div class="pg-field-label">\d/', $html) === 0, 'the number is never written in the markup');
	pg_assert_same(0, substr_count($html, 'pg-button-fill'), 'no filled button: the window\'s Save is the one');
	pg_assert_contains('class="pg-button pg-button-quiet pg-button-sm"><i class="bi bi-box-arrow-up-right" aria-hidden="true"></i>' . h(lang('Set up on claude.ai')), $html, 'one quiet button opens it');

	$css = (string) pg_test_css_bundle_text('assets/css/backend.min.css');
	pg_assert_contains('.pg-stepper-cards > .stepper-item > * { grid-column: 2; }', $css, 'a step with several children keeps them in the content column');
	pg_assert_true((bool) preg_match('/class="drawer-header border-bottom[^"]*\bp-5"/', $html), 'the standing frame has the real drawer\'s 16 px');
	pg_assert_contains('agent-marks/claude-plain.svg', $html, 'Claude\'s mark in the head, as the real drawer');
	pg_assert_contains('class="drawer-footer', $html, 'Close in the foot');
}

function test_look_examples_phone_pane()
{
	$pane = pg_look_examples_phone_pane();
	$css = (string) pg_test_css_bundle_text('assets/css/backend.min.css');
	$screen = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/design_examples.php');

	preg_match_all('/<h3 class="pg-title-status" id="pg_look_phone_([^"]+)"/', $pane, $drawn);
	pg_assert_same(array('drawer', 'round', 'pattern-settings', 'pattern-form', 'pattern-form-window', 'pattern-doc-head', 'pattern-choice', 'pattern-stepline'), $drawn[1], 'the phone pane draws the marked parts and patterns, in their order');
	preg_match_all('/\sid="([^"]+)"/', $pane, $ids);
	pg_assert_same(count($ids[1]), count(array_unique($ids[1])), 'no id twice in the phone pane');
	pg_assert_contains('<iframe class="pg-look-phone-frame" src="design_examples.php?phone=1" width="390"', pg_look_examples_phone_frame(), 'the frame is a phone\'s width');
	pg_assert_contains("width: 390px;\n  max-width: 100%;", $css, 'and stays inside a narrow window');
	pg_assert_contains("if (isset(\$_GET['phone'])) {", $screen, 'the screen draws the phone pane on its own page');
	pg_assert_true(strpos($screen, 'validate_area_access($user, \'designer\')') < strpos($screen, "isset(\$_GET['phone'])"), 'behind the same gate');
	pg_assert_contains('pg_look_examples_phone_frame()', $screen, 'and shows it under the two panes');

	$not_drawn = pg_look_examples_not_done()[1]['items'];
	pg_assert_true(!in_array(lang('Phone widths'), $not_drawn, true), 'phone widths left the not-drawn list');
	pg_assert_true(!in_array(lang('Dialogs and the settings modal'), $not_drawn, true), 'the settings pane is drawn; dialogs stay');
	pg_assert_true(in_array(lang('Dialogs'), $not_drawn, true), 'dialogs are not drawn yet');
}

function test_look_examples_mail_patterns_in_order()
{
	$ids = array_column(pg_look_examples_patterns('light'), 'id');
	$mail = array('pattern-tabs', 'pattern-values', 'pattern-choice', 'pattern-stepline', 'pattern-signin', 'pattern-result', 'pattern-confirm', 'pattern-confirm-go', 'pattern-switch');

	pg_assert_same($mail, array_slice($ids, -9), 'the e-mail drawing\'s seven parts, the confirm History takes back, then the switch rows, close the Patterns group');
	pg_assert_same(array('pattern-settings', 'pattern-form', 'pattern-form-window', 'pattern-doc-head', 'pattern-choice', 'pattern-stepline'), array_keys(array_filter(array_column(pg_look_examples_patterns('light'), 'phone', 'id'))), 'the phone pane takes the settings pane, the form drawer and window, the choice cards and the step line');
	pg_assert_contains('Look A: tabs with a state, value rows, choice cards, step line, provider', (string) pg_test_css_bundle_text('assets/css/backend.min.css'), 'the recipes in their own block');
}

function test_look_examples_tabs_with_a_state()
{
	$html = array_column(pg_look_examples_patterns('light'), 'html', 'id')['pattern-tabs'];

	pg_assert_same(2, substr_count($html, '<div class="pg-seg pg-seg-tall" role="tablist"'), 'the taller control, as tabs');
	pg_assert_same(4, substr_count($html, 'role="tab"'), 'two tabs a control');
	pg_assert_same(2, substr_count($html, 'aria-selected="true"'), 'one chosen a control');
	pg_assert_contains('<span class="pg-pill pg-tone-teal" title="' . h(lang('Ready')) . '"><span>' . h(lang('Ready')) . '</span></span>', $html, 'the state pill keeps its word as its title for the phone');
	pg_assert_contains('pg-tone-amber" title="' . h(lang('Sign-in needed')) . '"', $html, 'waiting on the person amber');
	pg_assert_contains('pg-tone-gray" title="' . h(lang('No box')) . '"', $html, 'nothing set up gray');

	$css = (string) pg_test_css_bundle_text('assets/css/backend.min.css');
	pg_assert_true(preg_match('/\.pg-seg-tall \.pg-seg-item \{\s*height: 34px;/', $css) === 1, '34 px items');
}

function test_look_examples_value_rows()
{
	$html = array_column(pg_look_examples_patterns('light'), 'html', 'id')['pattern-values'];

	pg_assert_same(1, substr_count($html, 'class="pg-card-inner"'), 'one inner card');
	pg_assert_same(2, substr_count($html, 'class="pg-value-row"'), 'a row a kind of mail');
	pg_assert_same(2, substr_count($html, 'class="pg-button pg-button-quiet pg-button-sm"'), 'Change quiet small at each row\'s end');
	pg_assert_same(0, substr_count($html, 'pg-button-fill'), 'no filled button: the window\'s Save is the one');
	pg_assert_same(1, substr_count($html, 'class="pg-field-help"'), 'one meta line under the card');
}

function test_look_examples_choice_cards()
{
	$html = array_column(pg_look_examples_patterns('dark'), 'html', 'id')['pattern-choice'];

	pg_assert_same(2, substr_count($html, '<div class="pg-start pg-start-choice">'), 'the starting-point cards as a radio group');
	pg_assert_same(6, substr_count($html, 'form-field form-field-card'), 'four ways, then the two sign-in set-ups');
	pg_assert_same(6, substr_count($html, 'class="pg-start-mark"'), 'each card its mark at the head\'s end');
	pg_assert_same(2, substr_count($html, ' checked>'), 'one chosen a group');
	pg_assert_same(2, substr_count($html, 'class="d-block pg-start-note"'), 'a note at the card\'s end');
	pg_assert_same(1, substr_count($html, '<label class="pg-field-label"'), 'under the group only the chosen card\'s fields');
	pg_assert_contains('<i class="bi bi-plus-lg" aria-hidden="true"></i>' . h(lang('Connect another Google account')), $html, 'quiet with its plus');
	pg_assert_same(0, substr_count($html, 'pg-button-fill'), 'no filled button in the pattern');
	pg_assert_contains('name="dark_look_way"', $html, 'the pane keeps the radio groups apart');

	$css = (string) pg_test_css_bundle_text('assets/css/backend.min.css');
	pg_assert_true(preg_match('/@media \(min-width: 576px\) \{\s*\.pg-start\.pg-start-choice \{\s*grid-template-columns: 1fr 1fr;/', $css) === 1, 'two a row, one under 576 px');
	pg_assert_contains('box-shadow: inset 0 0 0 2px var(--pg-accent), 0 0 0 4px', $css, 'the chosen card\'s ring');
}

function test_look_examples_step_line()
{
	$html = array_column(pg_look_examples_patterns('light'), 'html', 'id')['pattern-stepline'];

	pg_assert_same(3, substr_count($html, '<ol class="stepper pg-steps"'), 'the line at each of the three steps');
	pg_assert_same(9, substr_count($html, '<span class="pg-steps-name">'), 'a name a step, hidden on a phone but the current one');
	pg_assert_same(3, substr_count($html, 'aria-current="step"'), 'one current step a line');
	pg_assert_same(3, substr_count($html, 'stepper-item is-done'), 'step 2 has one finished step, step 3 two');
	pg_assert_true(preg_match('/<li[^>]*>\s*\d/', $html) === 0, 'the number is never written in the markup');

	$css = (string) pg_test_css_bundle_text('assets/css/backend.min.css');
	pg_assert_contains('content: "\F26E";', $css, 'a finished step shows the check');
	pg_assert_contains('.pg-steps .stepper-item:not([aria-current="step"]) > .pg-steps-name {', $css, 'on a phone the other steps keep their numbers');
}

function test_look_examples_provider_sign_in()
{
	$html = array_column(pg_look_examples_patterns('light'), 'html', 'id')['pattern-signin'];

	pg_assert_same(2, substr_count($html, 'class="pg-card-inner pg-signin"'), 'the centred inner card');
	pg_assert_same(1, substr_count($html, '<button type="button" class="pg-signin-google"><svg width="18" height="18"'), 'Google\'s own button, its G at 18 px');
	pg_assert_same(1, substr_count($html, '<button type="button" class="pg-signin-microsoft"><svg width="21" height="21"'), 'Microsoft\'s own button, its squares at 21 px');
	pg_assert_same(0, substr_count($html, 'pg-button'), 'neither takes a look A button class');
	pg_assert_same(0, substr_count($html, 'pg-tone-'), 'nor a tone');

	$css = (string) pg_test_css_bundle_text('assets/css/backend.min.css');
	pg_assert_contains("height: 40px;\n  border: 1px solid #747775;\n  border-radius: 4px;\n  color: #1f1f1f;", $css, 'Google\'s light button');
	pg_assert_contains("height: 41px;\n  border: 1px solid #8c8c8c;\n  border-radius: 0;\n  color: #5e5e5e;", $css, 'Microsoft\'s light button');
}

function test_look_examples_result_line()
{
	$html = array_column(pg_look_examples_patterns('light'), 'html', 'id')['pattern-result'];

	pg_assert_same(1, substr_count($html, '<div class="pg-result" role="status">'), 'the green line, read out');
	pg_assert_same(1, substr_count($html, 'class="pg-result-title"'), 'what happened');
	pg_assert_same(1, substr_count($html, 'class="pg-result-line"'), 'and one line more at most');
}

function test_look_examples_confirm_with_its_effects()
{
	$html = array_column(pg_look_examples_patterns('dark'), 'html', 'id')['pattern-confirm'];

	pg_assert_contains('role="dialog" aria-labelledby="dark_look_confirm_title"', $html, 'a dialog named by its title');
	pg_assert_contains('pg-icon-tile pg-icon-tile-lg pg-tone-rose', $html, 'the rose tile');
	pg_assert_same(1, substr_count($html, 'pg-effect pg-effect-keep'), 'what stays');
	pg_assert_same(2, substr_count($html, 'pg-effect pg-effect-go'), 'what goes');
	pg_assert_same(1, substr_count($html, 'pg-effect pg-effect-info'), 'what stays connected');
	pg_assert_true(strpos($html, 'pg-button-quiet') < strpos($html, 'pg-button-danger'), 'Cancel quiet, the danger button last');
	pg_assert_same(0, substr_count($html, 'pg-button-fill'), 'no filled button beside the danger one');
}

function test_look_examples_switch_rows()
{
	$html = array_column(pg_look_examples_patterns('dark'), 'html', 'id')['pattern-switch'];

	pg_assert_same(1, substr_count($html, '<div class="pg-set-fold">'), 'one card of rows, the folded rows\' frame');
	preg_match_all('/<div class="pg-set-switch-row[^"]*">(.*?)<\/div>(?=<div class="pg-set-switch-row|<\/div>)/', $html, $rows);
	pg_assert_same(8, count($rows[1]), 'a module a row');

	foreach ($rows[1] as $row) {
		$switches = substr_count($row, '<input type="checkbox" class="pg-switch"');
		$open = substr_count($row, 'class="pg-pill') + substr_count($row, h(lang('Open it')) . '<i class="bi bi-arrow-right"');
		pg_assert_true(($switches === 1 && $open === 0) || ($switches === 0 && $open === 2), 'one switch, or one state pill with Open');

		if ($switches === 1) {
			pg_assert_true(preg_match('/<label class="pg-set-fold-name" for="([^"]+)">.*id="\1"/', $row) === 1, 'the name is the switch\'s label');
			pg_assert_true(preg_match('/id="([^"]+)_line".*aria-describedby="\1_line"/', $row) === 1, 'the line is its description');
		}
	}

	pg_assert_same(0, preg_match('/<(a|button)[^>]*class="pg-set-switch-row/', $html), 'no row is a link or a button');
	pg_assert_same(2, substr_count($html, '>' . h(lang('Settings')) . '</button><input'), 'Settings quiet before the switch, on or off');
	pg_assert_same(1, substr_count($html, ' disabled>'), 'the row the viewer may not change');
	pg_assert_same(1, substr_count($html, 'pg-set-switch-row is-locked'), 'at half strength');
	pg_assert_same(1, substr_count($html, 'pg-set-switch-row is-off'), 'a category that is off greys its row');
	pg_assert_same(0, substr_count($html, 'pg-button-fill'), 'no filled button: the window\'s Save is the one');
	pg_assert_contains('class="pg-group-label-count"', $html, 'the count beside the group label');

	$css = (string) pg_test_css_bundle_text('assets/css/backend.min.css');
	pg_assert_contains('.pg-set-switch-row:has(> .pg-switch:not(:checked)) .pg-icon-tile', $css, 'a switch turned off greys the tile at once');
}

function test_look_examples_screen_gate_and_link()
{
	$screen = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/design_examples.php');
	$registry = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/settings/registry.php');

	pg_assert_contains("validate_area_access(\$user, 'designer');", $screen, 'Designer and above');
	pg_assert_contains("pg_look_examples_pane('light')", $screen, 'the light pane');
	pg_assert_contains("pg_look_examples_pane('dark')", $screen, 'the dark pane');
	pg_assert_contains("if (\$role <= 1) {\n        \$tools[] = array('label' => lang('Design examples'), 'icon' => 'bi-palette', 'url' => 'design_examples.php');", $registry, 'System tools links it under the same gate');
	pg_assert_contains("'design_examples.php'       => array(", $registry, 'with search words');
}

function test_look_examples_flow_box()
{
	$html = array_column(pg_look_examples_patterns('dark'), 'html', 'id')['pattern-flow-box'];

	pg_assert_same(4, substr_count($html, 'class="pgc-node wsf-card '), 'four boxes as cards');
	pg_assert_same(4, substr_count($html, '<span class="pg-icon-tile wsf-node-tile" aria-hidden="true">'), 'each with its tile');
	pg_assert_same(4, substr_count($html, '<div class="wsf-node-text"><div class="wsf-node-head"><span class="wsf-node-kind">'), 'then the kind');
	pg_assert_same(1, substr_count($html, 'pgc-selected'), 'one chosen');
	pg_assert_same(1, substr_count($html, 'wsf-bad'), 'one with a problem');
	pg_assert_same(1, substr_count($html, 'wsf-node-warn'), 'which carries the mark');
	pg_assert_same(2, substr_count($html, '<rect class="pgc-edge-pill"'), 'both arrows of the Condition carry their outcome');
	$value = substr($html, (int) strpos($html, 'wsf-card wsf-group-values'));
	pg_assert_same(0, substr_count(substr($value, 0, (int) strpos($value, '<p ')), 'pgc-port'), 'a value box, the last, has no port');
	pg_assert_contains('id="dark-flow-arrow"', $html, 'the arrowhead is the pane\'s own');
}

// The Flows editor's parts since the redraw: the layout beside Tidy and in
// More, a return arrow with its count row, top to bottom in a run with each
// returned box's pass, and the Variables group of the name's window.
function test_look_examples_flow_editor_parts()
{
	$patterns = array_column(pg_look_examples_patterns('dark'), 'html', 'id');
	$tools = $patterns['pattern-canvas-tools'];

	pg_assert_same(1, substr_count($tools, 'class="pg-seg pg-seg-icons wsf-layout"'), 'the layout beside Tidy, in the wide strip only');
	pg_assert_true(strpos($tools, 'wsf-tidy') < strpos($tools, 'wsf-layout'), 'after Tidy');
	pg_assert_same(1, substr_count($tools, 'data-layout="right" aria-pressed="true"'), 'the flow\'s own pressed');
	pg_assert_same(1, substr_count($tools, 'data-layout="down" aria-pressed="false"'), 'the other not');
	pg_assert_same(2, substr_count($tools, '<span class="pg-seg-label">'), 'each with its name for screen readers');
	pg_assert_contains('<i class="bi bi-arrow-down me-1" aria-hidden="true"></i>' . h(lang('Top to bottom')), $tools, 'the More row');

	$back = $patterns['pattern-flow-return'];
	pg_assert_same(1, substr_count($back, '<g class="pgc-edge pgc-edge-dashed wsf-edge-back"><path class="pgc-edge-line" d="M524 60 L540 60 Q548 60 548 68'), 'the return arrow dashed, out of the right edge and round');
	pg_assert_same(1, substr_count($back, 'stroke-dasharray="6 4"'), 'only the return arrow is dashed');
	pg_assert_contains(h(lang('No')) . ' · ' . "\u{21ba}" . ' 3</text>', $back, 'its pill: the outcome, then the count');
	pg_assert_contains('class="pg-input pg-input-sm wsf-number wsf-back-count" type="number" min="1" max="50" step="1" required', $back, 'the count row');
	pg_assert_contains('id="dark-flow-back-count"', $back, 'the count\'s id is the pane\'s own');

	$down = $patterns['pattern-flow-down'];
	pg_assert_same(1, substr_count($down, '<div class="wsf-run-view"><div class="pgc-stage wsf-embed pg-look-flow wsf-down"'), 'a run view laid out top to bottom');
	pg_assert_same(2, substr_count($down, '<span class="pg-pill wsf-run-pass">' . h(lang(array('string' => '{var:1} of {var:2}', 'vars' => array(2, 4)))) . '</span>'), 'both returned boxes show their pass');
	pg_assert_same(3, substr_count($down, '<span class="wsf-run-badge wsf-run-'), 'each box its state');
	pg_assert_contains('d="M122 288 L122 304 Q122 312 130 312', $down, 'the return leaves the foot');

	$vars = $patterns['pattern-flow-variables'];
	pg_assert_same(2, substr_count($vars, '<div class="wsf-link-row">'), 'a row a variable');
	pg_assert_same(1, substr_count($vars, 'bi-pencil'), 'the pencil only on the one the live version holds');
	pg_assert_same(2, substr_count($vars, 'bi-x-lg'), 'x on each');
	pg_assert_contains(h(lang('Add a variable')) . '</button>', $vars, 'Add a variable');
	pg_assert_contains('aria-describedby="dark-flow-var-name-help"', $vars, 'the name\'s help is the pane\'s own');
}

// The assistant's work card: drawn by the channel's own function, three
// states, the decisions only on the waiting one.
function test_look_examples_assist_card()
{
	$html = array_column(pg_look_examples_patterns('light'), 'html', 'id')['pattern-assist-card'];

	pg_assert_same(4, substr_count($html, 'class="pg-card-inner ws-assist-card ws-assist-'), 'three states, and one with a page design under it');
	pg_assert_same(1, substr_count($html, 'ws-assist-designs"'), 'the page design');
	pg_assert_contains('ws-assist-working', $html);
	pg_assert_contains('ws-assist-waiting', $html);
	pg_assert_contains('ws-assist-done', $html);
	pg_assert_same(1, substr_count($html, 'class="progress ws-assist-progress"'), 'the bar while it works');
	pg_assert_same(2, substr_count($html, 'data-ws-assist="apply"'), 'a yes for each waiting proposal');
	pg_assert_same(1, substr_count($html, 'data-ws-assist="apply-all"'), 'Approve all once');
	pg_assert_same(1, substr_count($html, 'class="ws-assist-question"'), 'the question');
	pg_assert_same(1, substr_count($html, 'data-ws-assist="stop"'), 'Stop while it works');
	pg_assert_same(0, substr_count($html, ' id="'), 'no ids, so both panes draw it');
}

// The confirm History takes back: blue tile, filled button, the History
// note, no danger button.
function test_look_examples_confirm_undone_by_history()
{
	$html = array_column(pg_look_examples_patterns('light'), 'html', 'id')['pattern-confirm-go'];

	pg_assert_contains('pg-icon-tile-lg pg-tone-blue', $html, 'a blue tile');
	pg_assert_contains('pg-button pg-button-fill', $html, 'a filled button');
	pg_assert_contains(h(lang('History keeps the page as it is now.')), $html, 'the History note');
	pg_assert_false(strpos($html, 'pg-button-danger') !== false, 'no danger button');
}

// The assistant's job record: drawn as the run view draws it, a finished
// job with its figures and a line of each tone, and a job that never
// started with its reason in place of the log.
function test_look_examples_assist_record()
{
	$html = array_column(pg_look_examples_patterns('light'), 'html', 'id')['pattern-assist-record'];

	pg_assert_same(3, substr_count($html, '<section class="pg-card-inner wsf-assist-record"'), 'three records');
	pg_assert_same(18, substr_count($html, 'class="pg-figure-grid-cell"'), 'six figures each');
	pg_assert_same(2, substr_count($html, 'class="wsf-assist-log"'), 'two logs');
	pg_assert_same(3, substr_count($html, ' wsf-assist-pass"'), 'the passes of a run that researched');
	pg_assert_same(3, substr_count($html, ' wsf-assist-line-under"'), 'what the research did, under it');
	pg_assert_contains('wsf-assist-line pg-tone-rose wsf-assist-refused', $html);
	pg_assert_contains('wsf-assist-line pg-tone-violet wsf-assist-question', $html);
	pg_assert_contains('wsf-assist-line pg-tone-amber wsf-assist-proposed', $html);
	pg_assert_contains('wsf-assist-line pg-tone-teal wsf-assist-decided', $html);
	pg_assert_same(1, substr_count($html, 'class="pg-text-2 wsf-assist-record-empty"'), 'the job that never started');
	pg_assert_same(1, substr_count($html, h(lang('Open the work card'))), 'the card\'s link on the first');
	pg_assert_same(0, substr_count($html, ' id="'), 'no ids, so both panes draw it');

	// The same parts as the canvas draws, in the same order.
	$script = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace_flow.js');

	foreach (array('wsf-assist-record-head', 'wsf-assist-record-kicker', 'wsf-assist-figures', 'wsf-assist-log', 'wsf-assist-line-time', 'wsf-assist-line-tile', 'wsf-assist-line-under', 'wsf-assist-line-tokens', 'wsf-assist-record-empty', 'wsf-assist-record-foot') as $class) {
		pg_assert_contains($class, $script, $class);
	}
}

function test_look_examples_rounder_parts()
{
	$css = (string) pg_test_css_bundle_text('assets/css/backend.min.css');
	$src = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/css/backend.src.css');
	$section = pg_look_examples_round_section('light');

	pg_assert_same('round', $section['id'], 'the rounder parts are a part of the screen');
	pg_assert_true(!empty($section['phone']), 'drawn in the phone pane too');
	pg_assert_contains('<div class="pg-round ', $section['html'], 'inside the scope that rounds them');

	// The measures of board R0, each a token on :root.
	$measures = array(
		'--pg-radius-round' => '999px', '--pg-radius-bubble' => '16px', '--pg-radius-chip' => '14px',
		'--pg-radius-task-card' => '16px', '--pg-radius-column' => '20px', '--pg-radius-menu' => '16px',
		'--pg-radius-dialog' => '20px', '--pg-radius-bottom-sheet' => '26px',
		'--pg-icon-button-round' => '30px', '--pg-icon-button-touch' => '40px',
	);

	foreach ($measures as $token => $value) {
		pg_assert_contains($token . ': ' . $value . ';', $src, $token . ' is ' . $value);
	}

	// The scope turns the control corners into pills and the icon button
	// into a 30 px circle, 40 px under 576 px; the recipes read the tokens.
	preg_match('/\n\.pg-round \{([^}]*)\}/', $src, $scope);
	pg_assert_true(!empty($scope), 'the .pg-round scope');

	foreach (array('button', 'button-sm', 'icon-button', 'icon-button-sm', 'seg', 'seg-item', 'field-sm') as $name) {
		pg_assert_contains('--pg-radius-' . $name . ': var(--pg-radius-round);', $scope[1], $name . ' is a pill in the scope');
	}

	pg_assert_contains('--pg-icon-button-size: var(--pg-icon-button-round);', $scope[1], '30 px icon buttons');
	pg_assert_true(preg_match('/@media \(max-width: 575\.98px\) \{\s*\.pg-round \{\s*--pg-icon-button-size: var\(--pg-icon-button-touch\);/', $src) === 1, '40 px on a phone');

	foreach (array('.pg-button {' => 'button', '.pg-button-sm {' => 'button-sm', '.pg-icon-button {' => 'icon-button', '.pg-icon-button-sm {' => 'icon-button-sm', '.pg-seg {' => 'seg', '.pg-seg-item {' => 'seg-item', '.pg-input-sm {' => 'field-sm', '.pg-input {' => 'field') as $rule => $token) {
		$at = strpos($src, "\n" . $rule . "\n");
		pg_assert_true($at !== false, $rule . ' is a recipe');
		$body = substr($src, $at, strpos($src, '}', $at) - $at);
		pg_assert_contains('border-radius: var(--pg-radius-' . $token . ');', $body, $rule . ' reads its corner token');
	}

	pg_assert_contains('.pg-round', $css, 'the scope is in the built stylesheet');
	pg_assert_contains('class="pg-seg-badge"', $section['html'], 'a tab\'s count as a round badge');
	pg_assert_contains('aria-pressed="true" title="', $section['html'], 'a pressed icon button with its name as title');

	// The filled icon button (a list bar's "new" under 576 px) keeps the
	// fill on hover; a menu in the scope takes the menu corner.
	pg_assert_contains('class="pg-icon-button pg-icon-button-fill" title="New table"', $section['html'], 'the round filled "new" is shown');
	pg_assert_true(preg_match('/\n\.pg-icon-button\.pg-icon-button-fill,\n\.pg-icon-button\.pg-icon-button-fill:hover \{\n  color: var\(--pg-on-accent-fill\);/', $src) === 1, 'the fill recipe, hover included');
	pg_assert_contains(".pg-round .menu {\n  --bs-menu-border-radius: var(--pg-radius-menu);", $src, 'a menu in the scope has the menu corner');
}

function test_look_examples_draw_the_looks_without_a_side_bar()
{
	$sections = array();
	foreach (pg_look_examples('light') as $section) {
		$sections[$section['id']] = $section;
	}

	foreach (array('chosen', 'kind', 'state') as $id) {
		pg_assert_true(isset($sections[$id]), $id . ' is a section');
	}
	pg_assert_contains('pg-chosen" aria-current="true"', $sections['chosen']['html'], 'the chosen row carries aria-current');
	pg_assert_contains('pg-chosen-fill" aria-current="page"', $sections['chosen']['html'], 'the chosen side link carries aria-current="page"');
	pg_assert_same(2, substr_count($sections['kind']['html'], 'class="pg-kind-label"'), 'each card names its kind with a word');
	pg_assert_contains('class="pg-pill pg-tone-rose">' . h(lang('Urgent')), $sections['state']['html'], 'a state badge carries its word');
	pg_assert_contains('role="img" aria-label="' . h(lang('Urgent')) . '" title="' . h(lang('Urgent')) . '"', $sections['state']['html'], 'a dot is named and titled by its word');

	// The looks themselves draw no bar on a left edge.
	$css = (string) pg_test_read_source(dirname(__DIR__) . '/pinegrap/assets/css/backend.src.css');
	$from = strpos($css, 'Look A: without a side bar.');
	pg_assert_true($from !== false, 'the look block is in backend.src.css');
	$from = strrpos(substr($css, 0, $from), '/* ====');
	$to = strpos($css, '/* ====', $from + 7);
	pg_assert_same(0, pg_look_bar_count(($to === false) ? substr($css, $from) : substr($css, $from, $to - $from)), 'the look block draws no side bar');
}

// The assistant talk: two holders the talk's own script mounts, on samples
// shaped by the talk's own server functions; a sample answers every request.
function test_look_examples_assistant_talk()
{
	foreach (array('light', 'dark') as $pane) {
		$html = array_column(pg_look_examples_patterns($pane), 'html', 'id')['pattern-assistant-talk'];

		pg_assert_contains('data-pg-look-talk="rest" data-pg-look-talk-id="' . $pane . '_look_talk_rest"', $html, $pane . ': the talk at rest');
		pg_assert_contains('data-pg-look-talk="running" data-pg-look-talk-id="' . $pane . '_look_talk_running"', $html, $pane . ': the talk while a request runs');
		pg_assert_same(2, substr_count($html, '<div class="pg-assistant-talk"></div>'), $pane . ': no line drawn on the server');
	}

	$samples = pg_look_examples_talk_samples(mktime(15, 0, 0, 12, 17, 2026));
	$rest = $samples['rest'];
	$answer = $rest['lines'][1];
	$later = $rest['lines'][3];

	pg_assert_same(false, $rest['running'], 'at rest: Send');
	pg_assert_same(array('ai', 'claude'), array_column($rest['assistants'], 'key'), 'two assistants: the name is the picker');
	pg_assert_true(isset($rest['context']['percent']) && isset($rest['words']['send']), 'the ring\'s figure and the words');
	pg_assert_same('ask', $answer['leave']['state'], 'the leave card asks');
	pg_assert_true($answer['leave']['once'], 'with "This time"');
	pg_assert_same('given', $later['leave']['state'], 'the quiet line that takes it back');
	pg_assert_same(1, count($answer['pictures']), 'the picture\'s card');
	pg_assert_same(1, count($answer['designs']), 'the design\'s card');
	pg_assert_contains('pptx', implode(' ', array_column($answer['designs'][0]['rows'], 'kind')), 'its Download offers the slides');
	pg_assert_same(1, count($answer['videos']), 'the video\'s card');
	pg_assert_same(1, count($answer['documents']), 'the document\'s card');
	pg_assert_same(array('apply' => 2, 'dismiss' => 2), $answer['bulk'], 'two proposals and the "Apply all" row');
	pg_assert_same('applied', $later['cards'][0]['status'], 'a decided card');
	pg_assert_same(null, $later['bulk'], 'no row under one card');

	$stopped = $rest['lines'][5]['permission'];
	pg_assert_same('ask', $stopped['state'], 'the card "Permission needed" with its button');
	pg_assert_same('Pinegrap AI', $stopped['app'], 'the application it is for');
	pg_assert_same(lang('Orders') . ' · ' . lang('Read only'), $stopped['permission'], 'the permission by its Application Access label');

	$running = $samples['running'];
	pg_assert_same(true, $running['running'], 'while a request runs: Stop');
	pg_assert_same(1, count(array_filter(array_column($running['work'], 'run'))), 'a piece drawn with its progress line');
	pg_assert_same(1, count(array_filter(array_column($running['work'], 'wait'))), 'a piece waiting for a tab');
	pg_assert_contains('124 / 300', implode(' ', array_column($running['work'], 'text')), 'how far it got');

	$screen = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/design_examples.php');
	pg_assert_contains('pg_look_examples_talk_data()', $screen, 'the samples printed once');
	pg_assert_contains("pg_js_bundle_tags_once('assets/js/pg_assistant.min.js')", $screen, 'the talk\'s own script');
	pg_assert_contains('send: sample', $screen, 'every request answered by the sample');
	pg_assert_contains('talk.pause()', $screen, 'the sample reads nothing');
	pg_assert_contains('line.permission.id += ', $screen, 'a pane\'s permission card is its own: the script keeps a card by its id');
}

// mount() sends every request through one sender, the holder's own when it
// gives one; api.php's by default.
function test_look_examples_assistant_talk_sender()
{
	$js = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/pg_assistant_talk.js');
	$from = strpos($js, '    function mount(holder, data, opts) {');
	$to = strpos($js, "\n    window.pgAssistantTalk = ");
	$mount = substr($js, $from, $to - $from);

	pg_assert_contains('var send = opts.send || apiSend;', $mount, 'the sender, api.php by default');
	pg_assert_contains(': apiSendFile;', $mount, 'a file by default as before');
	pg_assert_same(0, preg_match_all('/(?<![.\w])apiSend(File)?\(/', $mount), 'no request past the sender');
	pg_assert_contains('window.pgAssistantTalk = {mount: mount, send: apiSend, lineKeys: lineKeys, rows: rows, escapeOpen: escapeOpen};', $js, 'the other screens keep api.php\'s');
}
