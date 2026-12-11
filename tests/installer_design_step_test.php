<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The installer's Design step (includes/install/design.php): the purpose
 * chips and their counts, the search box, "later" and the classic sample
 * site's link; the chosen template's theme (four ready themes and "All
 * themes"); the answers it keeps for the first day
 * (includes/fn/install_first_day.php) and the last steps that write them
 * (includes/fn/install_owed.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/install/frame.php');
require_once(PG_FUNCTIONS_DIR . '/includes/install/design.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/install_first_day.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/install_owed.php');

function installer_design_step_test_args($changes = array())
{
	return array_merge(array(
		'purposes' => pg_install_ui_design_purposes(array('pinegrap-store' => 'shop', 'pinegrap-boutique' => 'shop', 'pinegrap-law' => 'company', 'plain' => ''), pg_launch_journey_purpose_cards()),
		'purpose' => '',
		'hidden' => '<input type="hidden" id="site_purpose" name="site_purpose" value="">',
		'theme_fields' => '<input type="hidden" name="design_template_look" id="design_template_look" value="elegant">',
		'theme_data' => '{"catalog":{}}',
		'tiles' => '<div class="pg-design-tile"></div>',
		'count' => 4,
		'selected' => 'pinegrap-store',
	), $changes);
}

function test_installer_design_purposes_follow_the_journey()
{
	$chips = pg_install_ui_design_purposes(array('pinegrap-store' => 'shop', 'pinegrap-boutique' => 'shop', 'pinegrap-law' => 'company', 'plain' => ''), pg_launch_journey_purpose_cards());

	pg_assert_same(pg_launch_journey_purposes(), array_keys($chips), 'one chip per purpose of the set-up journey, in its order');
	pg_assert_same(2, $chips['shop']['count'], 'a chip counts the templates made for it');
	pg_assert_same(1, $chips['company']['count']);
	pg_assert_same(0, $chips['agency']['count'], 'a purpose no template is made for counts none');
	pg_assert_same('bi-bag', $chips['shop']['icon']);
}

function test_installer_design_step_markup()
{
	$html = pg_install_ui_design_step(installer_design_step_test_args(array('purpose' => 'shop')));

	pg_assert_contains('data-panel="4"', $html, 'the fourth step of the frame');
	pg_assert_contains('<legend class="pg-field-label" id="pg_purpose_label">' . h(lang('What is this site for?')) . '</legend>', $html, 'the question on top');
	pg_assert_contains('data-pg-purpose="shop" aria-pressed="true"', $html, 'the answer kept from a refused post is pressed');
	pg_assert_contains('data-pg-purpose="company" aria-pressed="false"', $html);
	pg_assert_contains('<input type="search" id="pg_design_search"', $html, 'a search box beside the chips');
	pg_assert_false(strpos($html, 'name="pg_design_search"') !== false, 'the search is not posted');
	pg_assert_contains('id="pg_design_later" data-design="later"', $html, '"later" is a choice of the group');
	pg_assert_contains('id="pg_design_standard" data-design="standard"', $html, 'the classic sample site is a link-sized button');
	pg_assert_contains('aria-pressed="false" aria-describedby="pg_design_classic_note pg_design_classic_english"', $html, 'not chosen');
	pg_assert_contains('<div class="pg-field-help d-none" id="pg_design_classic_english">', $html, 'English or no language: no line that the classic site is English');
	pg_assert_contains('<div class="pg-field-help" id="pg_design_classic_english">' . h(lang('The classic sample site is in English.')) . '</div>', pg_install_ui_design_step(installer_design_step_test_args(array('language' => 'tr'))), 'another language: one quiet line under the link');
	pg_assert_false(strpos($html, lang('Standard installation')) !== false, 'no "Standard installation" row');
	pg_assert_contains('pg-install-foot', $html, 'the frame\'s foot');
}

function test_installer_design_step_theme()
{
	$html = pg_install_ui_design_step(installer_design_step_test_args());

	pg_assert_contains('<span class="pg-field-label" id="pg_design_theme_label">' . h(lang('Theme')) . '</span>', $html, 'the head line "Theme"');
	pg_assert_contains('id="pg_design_theme_name"', $html, 'beside it the worn pair\'s name');
	pg_assert_contains('<div class="pg-design-theme-cards" id="pg_design_theme_cards"></div>', $html, 'the box the four cards are drawn in');
	pg_assert_contains('id="pg_design_theme_all" aria-haspopup="dialog"><i class="bi bi-grid" aria-hidden="true"></i>' . h(lang('All themes')) . '</button>', $html, '"All themes" opens a dialog');
	pg_assert_contains('name="design_template_look" id="design_template_look"', $html, 'the look travels with the form');
	pg_assert_contains('<script type="application/json" id="pg_design_theme_data">{"catalog":{}}</script>', $html, 'the picker\'s data');
	pg_assert_contains(h(lang('You can change both later in the editor, under Settings, Design, Theme.')), $html, 'the sentence stays under the cards');
	pg_assert_false(strpos($html, 'pg-design-swatch') !== false, 'no palette dots');
	pg_assert_false(strpos($html, 'role="radiogroup" aria-label="' . h(lang('Look')) . '"') !== false, 'no look chips');
}

function test_installer_design_theme_pairs()
{
	$ready = array(
		array('look' => 'modern-soft', 'palette' => 'classic'),
		array('look' => 'organic', 'palette' => 'pine'),
		array('look' => 'display', 'palette' => 'onyx'),
		array('look' => 'luxe', 'palette' => 'plum'),
	);
	$template = array(
		array('look' => 'elegant', 'palette' => 'terracotta'),
		array('look' => 'elegant', 'palette' => 'ink-sand'),
	);

	pg_assert_same(array(
		array('look' => 'elegant', 'palette' => 'terracotta'),
		array('look' => 'elegant', 'palette' => 'ink-sand'),
		array('look' => 'modern-soft', 'palette' => 'classic'),
		array('look' => 'organic', 'palette' => 'pine'),
	), pg_install_ui_design_pairs('elegant', 'terracotta', $template, $ready), 'its own pair first, no pair twice, the ready pairs fill four');

	pg_assert_same(array('look' => 'modern-soft', 'palette' => ''), pg_install_ui_design_pairs('modern-soft', '', $template, $ready)[0], 'a template naming no palette wears Bootstrap\'s first');
	pg_assert_same(4, count(pg_install_ui_design_pairs('elegant', 'terracotta', array(), $ready)), 'a template naming no pairs gets the ready ones');
	pg_assert_same(2, count(pg_install_ui_design_pairs('elegant', 'terracotta', array(array('bad')), $ready, 2)), 'a broken pair is left out; the limit holds');
}

function test_installer_design_step_marks_the_choice()
{
	pg_assert_contains('pg-design-later selected', pg_install_ui_design_step(installer_design_step_test_args(array('selected' => 'later'))), '"later" chosen');
	pg_assert_contains('pg-design-standard selected', pg_install_ui_design_step(installer_design_step_test_args(array('selected' => 'standard'))), 'the classic sample site chosen');
}

function test_installer_site_purpose_and_answers()
{
	pg_assert_same('shop', pg_install_site_purpose('shop'));
	pg_assert_same('', pg_install_site_purpose('shops'), 'only a purpose of the journey');
	pg_assert_same('', pg_install_site_purpose(array('shop')));
	pg_assert_same('', pg_install_site_purpose(null));

	pg_assert_same(array('purpose' => 'blog', 'design_later' => false), pg_install_first_day_answers('blog', 'template'));
	pg_assert_same(array('purpose' => '', 'design_later' => true), pg_install_first_day_answers('', 'later'));
	pg_assert_same(array('purpose' => '', 'design_later' => false), pg_install_first_day_answers('x', 'standard'));
}

function test_installer_answers_are_owed_last_steps()
{
	$owed = pg_install_owed_new('en', array(), 1, false, null);
	$pending = pg_install_owed_pending($owed);

	pg_assert_false(in_array('site_purpose', $pending, true), 'a state without answers owes none');
	pg_assert_false(in_array('design_later', $pending, true));

	$owed['answers'] = pg_install_first_day_answers('clinic', 'later');
	$pending = pg_install_owed_pending($owed);

	pg_assert_same(array('site_purpose', 'design_later'), array_slice($pending, -2), 'the purpose and "later" are written last');

	$owed['design'] = array('template' => 'bakery', 'name' => 'Bakery', 'starters' => array(), 'look' => '', 'palette' => '');
	pg_assert_false(in_array('design_later', pg_install_owed_pending($owed), true), 'a template written leaves no "later"');

	$backup = pg_install_owed_new('', array(), 1, false, null);
	$backup['answers'] = pg_install_first_day_answers('clinic', 'later');
	pg_assert_same(array(), pg_install_owed_pending($backup), 'a restored backup is never given the answers');
}

function test_installer_design_step_is_wired()
{
	$php = (string) file_get_contents(PG_FUNCTIONS_DIR . '/install/index.php');
	$js = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_install.js');

	pg_assert_contains("' . pg_install_ui_design_step(array(", $php, 'the step is drawn by the frame');
	pg_assert_contains("'id' => 'site_purpose',", $php, 'the purpose travels with the form');
	pg_assert_contains("if (!in_array((string) \$liveform->get_field_value('design_template'), array('', 'standard', 'later'), true)) {", $php, '"later" is not a template');
	pg_assert_contains("\$install_restore['owed']['answers'] = ", $php, 'the answers are owed with the last steps');
	pg_assert_contains('data-purpose="\' . h($install_design_purposes[$design_template[\'id\']]) . \'"', $php, 'a tile names the purpose it is made for');
	pg_assert_contains('PGInstall.filterDesigns = function () {', $js, 'the chips and the search narrow the tiles');
}
