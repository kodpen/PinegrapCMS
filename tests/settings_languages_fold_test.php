<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Site Settings > Languages and Translation as folded rows: the rows' order
 * and names, each part's line of state and pill, and the names that stay
 * (card ids, field names, the one fold of the pane).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_SETTINGS_ENTRY')) {
	define('PG_SETTINGS_ENTRY', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/settings/fold.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/languages_settings_fold.php');

function test_settings_languages_fold_order_and_names()
{
	pg_assert_same(array('languages', 'language-redirect', 'translation-engines'), pg_languages_fold_order(), 'the rows in the plan\'s order');

	$names = array();

	foreach (pg_languages_fold_order() as $key) {
		$face = pg_languages_fold_face($key);
		$names[] = $face['name'];
		pg_assert_true(strpos($face['icon'], 'bi-') === 0, $key . ': an icon');
	}

	pg_assert_same(array(lang('Site languages'), lang('Automatic language redirect'), lang('Translation engines')), $names, 'the rows\' names');
}

function test_settings_languages_fold_names()
{
	pg_assert_same('', pg_languages_fold_names(array()), 'no name');
	pg_assert_same('English', pg_languages_fold_names(array('English', '')), 'one name, an empty one dropped');
	pg_assert_same(lang(array('string' => '{var:1} and {var:2}', 'vars' => array('English', 'German'))), pg_languages_fold_names(array('English', 'German')), 'two names');
	pg_assert_same(lang(array('string' => '{var:1} and {var:2}', 'vars' => array('English, German', 'French'))), pg_languages_fold_names(array('English', 'German', 'French')), 'three names');
	pg_assert_same(lang(array('string' => '{var:1} and {var:2}', 'vars' => array('English, German, French', 'Arabic'))), pg_languages_fold_names(array('English', 'German', 'French', 'Arabic')), 'four names, none counted');
	pg_assert_same('English, German, French and 2 more languages', pg_languages_fold_names(array('English', 'German', 'French', 'Arabic', 'Greek')), 'three names, then how many more languages');
	pg_assert_same('Browser, Claude, Google and 2 more engines', pg_languages_fold_names(array('Browser', 'Claude', 'Google', 'Pinegrap AI', 'Gemini'), 'engines'), 'engines are counted as engines');
}

function test_settings_languages_fold_languages()
{
	$none = pg_languages_fold_languages('Turkish', array());
	pg_assert_same(lang(array('string' => 'Only {var:1}: no other language yet', 'vars' => array('Turkish'))), $none['line'], 'no target language');
	pg_assert_same(null, $none['pill'], 'no pill without a target');
	pg_assert_false($none['attention'], 'a single language asks for no attention');

	$two = pg_languages_fold_languages('Turkish', array(array('name' => 'English', 'served' => true), array('name' => 'German', 'served' => false)));
	pg_assert_same('Turkish · ' . lang(array('string' => 'also in {var:1}', 'vars' => array(pg_languages_fold_names(array('English', 'German'))))), $two['line'], 'the source, then the targets');
	pg_assert_same(array(lang(array('string' => '{var:1} not served', 'vars' => array(1))), 'pg-tone-gray'), $two['pill'], 'the targets that are off counted');

	$served = pg_languages_fold_languages('Turkish', array(array('name' => 'English', 'served' => true)));
	pg_assert_same(null, $served['pill'], 'no pill when every target is served');
}

function test_settings_languages_fold_redirect()
{
	$off = pg_languages_fold_redirect(false, 'both', 'home', 2);
	pg_assert_same(lang('Off'), $off['line'], 'off');
	pg_assert_same(null, $off['pill'], 'off: the line says it');
	pg_assert_false($off['attention'], 'off asks for no attention');

	$on = pg_languages_fold_redirect(true, 'both', 'home', 1);
	pg_assert_same(lang('By browser language, then location') . ' · ' . lang('the home page only'), $on['line'], 'both, home page');
	pg_assert_same(array(lang('On'), 'pg-tone-teal'), $on['pill'], 'an On pill');
	pg_assert_false($on['attention'], 'working');

	pg_assert_same(lang('By browser language only') . ' · ' . lang('every page'), pg_languages_fold_redirect(true, 'language', 'all', 1)['line'], 'browser only, every page');
	pg_assert_same(lang('By location only') . ' · ' . lang('the home page only'), pg_languages_fold_redirect(true, 'country', 'home', 3)['line'], 'location only');

	$empty = pg_languages_fold_redirect(true, 'both', 'home', 0);
	pg_assert_same(lang('On, but no language is served'), $empty['line'], 'on with nothing to send to');
	pg_assert_true($empty['attention'], 'asks for attention');
}

// Only a page drawn from a design exists in the other languages, so the
// redirect leaves a home page that is not one where it is
// (pg_lang_redirect_page()). With "The home page only" chosen nobody was
// ever redirected while the row said On and the operator's own check said
// "you would be sent to Deutsch".
function test_settings_languages_fold_redirect_home_not_designed()
{
	$home = pg_languages_fold_redirect(true, 'language', 'home', 1, false);
	pg_assert_same(lang('On, but the home page is not drawn from a design'), $home['line'], 'home only, the home page not a design');
	pg_assert_same(array(lang('On'), 'pg-tone-amber'), $home['pill'], 'an amber On pill');
	pg_assert_true($home['attention'], 'asks for attention: nobody is redirected');

	$all = pg_languages_fold_redirect(true, 'language', 'all', 1, false);
	pg_assert_same(lang('By browser language only') . ' · ' . lang('every page'), $all['line'], 'every page: the pages of a design are still redirected');
	pg_assert_false($all['attention'], 'every page asks for nothing');

	pg_assert_false(pg_languages_fold_redirect(true, 'language', 'home', 1, true)['attention'], 'a designed home page is redirected');

	$source = file_get_contents(PG_FUNCTIONS_DIR . '/includes/settings/languages.php');
	pg_assert_true(strpos($source, 'pg_lang_redirect_home_designed()') !== false, 'the pane asks whether the home page is drawn from a design');
	pg_assert_true(strpos($source, "lang('The home page is not drawn from a design, so it has no other language and nobody is redirected from it. Choose Every page of a design, or draw the home page in the Page Design Studio.')") !== false, 'the open row says why');
}

function test_settings_languages_fold_engines()
{
	$off = pg_languages_fold_engines(array('Browser', 'Claude'), false);
	pg_assert_same(lang(array('string' => '{var:1} ready', 'vars' => array(pg_languages_fold_names(array('Browser', 'Claude'))))) . ' · ' . lang('Google Cloud Translation not connected'), $off['line'], 'ready engines, Google not connected');
	pg_assert_false($off['attention'], 'Google is one choice among several');

	$on = pg_languages_fold_engines(array('Google Cloud Translation'), true);
	pg_assert_same(lang(array('string' => '{var:1} ready', 'vars' => array('Google Cloud Translation'))), $on['line'], 'Google connected says nothing more');

	pg_assert_same(lang('No engine is ready'), pg_languages_fold_engines(array(), true)['line'], 'nothing ready');
	pg_assert_true(pg_languages_fold_not_ready()['attention'], 'a part waiting for the upgrade asks for attention');
}

function test_settings_languages_fold_pane_keeps_its_names()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/settings/languages.php');

	foreach (array('pgset-languages', 'pgset-language-redirect', 'pgset-translation-engines', 'pgsub-google-translate') as $id) {
		pg_assert_true(strpos($source, 'id="' . $id . '"') !== false, $id . ' kept');
	}

	foreach (array('translation_source_language', 'translation_add_language', 'language_redirect', 'language_redirect_fallback', 'translation_attribution', 'translation_style_note') as $field) {
		pg_assert_true(strpos($source, 'name="' . $field . '"') !== false, $field . ' kept');
	}

	// The redirect's two choices are segmented controls named by their helper.
	foreach (array('language_redirect_mode', 'language_redirect_scope') as $field) {
		pg_assert_true(strpos($source, "\$language_redirect_seg('" . $field . "', array(") !== false, $field . ' kept');
	}

	pg_assert_true(strpos($source, 'name="\' . $name . \'"') !== false, 'the helper names the radios');

	pg_assert_same(1, substr_count($source, '$pg_settings_cards[]'), 'the pane is one fold');
	pg_assert_true(strpos($source, 'pg_settings_fold($languages_rows)') !== false, 'drawn as folded rows');
}

function test_settings_languages_target_line()
{
	pg_assert_same('/en/ · Claude', pg_languages_target_line('en', 'Claude', '', null, 'reviewed'), 'the address and the engine; the default policy is not said');
	pg_assert_same('/pt-br/ · ' . lang(array('string' => '{var:1}, then {var:2}', 'vars' => array('Claude', 'Browser engine'))) . ' · ' . lang('translated on save'), pg_languages_target_line('/pt-br/', 'Claude', 'Browser engine', true, 'reviewed'), 'the fallback after the engine, translated on save');
	pg_assert_same('/de/ · Google · ' . lang('machine translations too in search engines'), pg_languages_target_line('de', 'Google', 'Google', false, 'all'), 'a fallback equal to the engine is not repeated; machine translations indexed');
	pg_assert_same('/ar/ · By hand · ' . lang('not in search engines'), pg_languages_target_line('ar', 'By hand', '', false, 'none'), 'not indexed');
}

function test_settings_languages_engine_rows()
{
	$engines = array(
		'manual'    => array('label' => 'By hand', 'ready' => true, 'reason' => ''),
		'google'    => array('label' => 'Google Cloud Translation', 'ready' => false, 'reason' => 'No key'),
		'chrome'    => array('label' => 'Browser', 'ready' => true, 'reason' => ''),
		'chrome_ai' => array('label' => 'Browser AI', 'ready' => true, 'reason' => ''),
		'ai'        => array('label' => 'Pinegrap AI', 'ready' => false, 'reason' => 'No model connection.'),
		'claude'    => array('label' => 'Claude', 'ready' => true, 'reason' => ''),
		'import'    => array('label' => 'CSV import', 'ready' => true, 'reason' => ''),
	);

	$rows = pg_languages_engine_rows($engines);

	pg_assert_same(array('chrome', 'chrome_ai', 'ai', 'claude'), array_column($rows, 'key'), 'Google has its connect row; By hand and CSV import are no engines to wait for');
	pg_assert_same('Browser', $rows[0]['name']);
	pg_assert_true($rows[0]['ready'], 'the browser engine needs nothing on the server');
	pg_assert_false($rows[2]['ready'], 'Pinegrap AI without its connection');
	pg_assert_same('No model connection.', $rows[2]['line'], 'a waiting engine says what it waits for');
	pg_assert_same(lang('Uses the routine under Site Settings › Assistants and agents, with the style note and the glossary.'), $rows[3]['line'], 'a ready engine says how it runs');

	foreach ($rows as $row) {
		pg_assert_true(($row['icon'] !== '') && ($row['tone'] !== ''), $row['key'] . ' has a tile');
	}

	pg_assert_same(array(), pg_languages_engine_rows(array()), 'no engines, no rows');
}

function test_settings_languages_target_list_shows_five()
{
	// Every settings list shows five rows, then "Show all N" and a drawer
	// with every row (ui/settings-fold-rows.md); the rows past the fifth
	// stay in the form, hidden, so a ticked Remove box still posts.
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/settings/languages.php');

	pg_assert_true(strpos($source, 'ws_assistants_list_cut(') !== false, 'the target languages use the settings lists\' one cut');
	pg_assert_true(strpos($source, "ws_assistants_show_all_html('languages', count(\$translation_rows))") !== false, '"Show all N" under the list');
	pg_assert_true(strpos($source, "pg_settings_drawer('pgset-languages-all'") !== false, 'the drawer "Show all N" opens');
	pg_assert_true(strpos($source, 'pg-set-lang-row d-none" data-pg-lang-past') !== false, 'a row past the fifth stays in the form, hidden');
	pg_assert_true(strpos($source, 'row.hasAttribute("data-pg-lang-past")') !== false, 'a hidden row marked for removal comes into view');
	pg_assert_same(1, substr_count($source, 'data-pg-lang-remove-box data-pg-confirm-ticked'), 'one Remove box a language: the drawer\'s copies carry none');
	pg_assert_true(strpos($source, 'function rowsOf(code)') !== false, 'Remove and Undo mark the row and its copy alike');

	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistants_fold.php');
	pg_assert_same('', ws_assistants_show_all_html('languages', 5), 'five languages: no button');
	pg_assert_true(strpos(ws_assistants_show_all_html('languages', 6), 'data-bs-target="#pgset-languages-all"') !== false, 'six languages: the button opens the drawer');
}

function test_settings_languages_undo_keeps_its_word_on_a_phone()
{
	// Under 576 px a language row's .pg-btn-label is hidden, so Edit keeps
	// only its pencil; Undo has no icon, so its word must not be that label.
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/settings/languages.php');

	pg_assert_true(strpos($source, "data-pg-lang-undo data-pg-lang-removed>' . h(lang('Undo')) . '</button>") !== false, 'Undo is a plain word');
	pg_assert_true(strpos($source, "data-pg-lang-undo data-pg-lang-removed><span class=\"pg-btn-label\">") === false, 'Undo has no label the phone width hides');
}
