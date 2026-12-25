<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The panel's languages (includes/fn/software_languages.php): the shipped
 * list cut to the wording on disk, the codes config.software_language can
 * store and the migration step that widens its ENUM, and the places that
 * read the list instead of naming English and Turkish.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// A page that reads no database (test_secure_mode.php) speaks the config
// file's language, else the browser's, as the installer does: a Turkish
// site keeps its language in the database only.
function test_software_languages_without_database()
{
	pg_assert_same('tr', pg_software_language_without_database('', '', 'tr-TR,tr;q=0.9,en;q=0.8'), 'the browser on a site with no constant');
	pg_assert_same('de', pg_software_language_without_database('de', '', 'tr-TR'), 'the enforced language first');
	pg_assert_same('de', pg_software_language_without_database('', 'de', 'tr-TR'), 'the config default before the browser');
	pg_assert_same('tr', pg_software_language_without_database('undefined', 'xx', 'tr'), 'a constant with no wording is skipped');
	pg_assert_same('en', pg_software_language_without_database('', '', ''), 'English when nothing names one');
	pg_assert_same('en', pg_software_language_without_database('../tr', '', 'it'), 'no path from a constant');
}

// The one list of yes and no knows what every offered panel writes for
// them, so a file from a panel in another language is read. A new language
// adds its two words to pg_yes_no_words().
function test_software_languages_yes_no_words()
{
	$words = pg_yes_no_words();

	foreach (pg_software_languages() as $code => $language) {
		foreach (array('Yes' => true, 'No' => false) as $word => $means) {
			$written = mb_strtolower(($code === 'en') ? $word : (string) lang(array('string' => $word, 'language' => $code, 'if_known' => true)));
			pg_assert_same($means, $words[$written] ?? null, $code . ': ' . $word . ' is ' . $written);
		}
	}
}

// The words of an Opt In cell: a no in one language that is a yes in another
// could only be read by a guess, and the words other imports know keep their
// meaning here, but for a dash, which many files write for an empty cell.
function test_software_languages_opt_in_words()
{
	$seen = array();

	foreach (pg_opt_in_words() as $word => $answer) {
		$bare = pg_list_search_bare(pg_list_search_fold($word));

		pg_assert_same($answer, $seen[$bare] ?? $answer, $word . ' means one thing');
		pg_assert_same($answer, pg_opt_in_answer(mb_strtoupper((string) $word)), $word . ' in capitals');
		pg_assert_same($answer, pg_opt_in_answer(' ' . $bare . ' '), $word . ' without its accents');
		pg_assert_same((int) $answer, pg_import_yes_no((string) $word) ?? (int) $answer, $word . ' means the same to the other imports');
		$seen[$bare] = $answer;
	}

	foreach (pg_yes_no_words() as $word => $answer) {
		pg_assert_same($answer, pg_opt_in_answer($word), $word);
	}

	foreach (array('', '-', '—', 'o', 'O', 'maybe', 'never subscribed', '-1') as $cell) {
		pg_assert_same(null, pg_opt_in_answer($cell), '"' . $cell . '" says nothing');
	}
}

// A throwaway includes/local with the given language folders, each holding
// one shard ('' for an empty folder).
function pg_test_software_languages_local($folders)
{
	$dir = sys_get_temp_dir() . '/pg_software_languages_' . uniqid('', true);
	mkdir($dir);

	foreach ($folders as $code => $shard) {
		mkdir($dir . '/' . $code);

		if ($shard !== '') {
			file_put_contents($dir . '/' . $code . '/' . $shard, '{}');
		}
	}

	return $dir;
}

function pg_test_software_languages_cleanup($dir)
{
	foreach (glob($dir . '/*/*.json') as $file) {
		unlink($file);
	}

	foreach (glob($dir . '/*', GLOB_ONLYDIR) as $folder) {
		rmdir($folder);
	}

	rmdir($dir);
}

// The shipped install offers English, Turkish, German, Spanish and French, with their own names.
function test_software_languages_shipped()
{
	$languages = pg_software_languages();

	pg_assert_same(array('en', 'tr', 'de', 'es', 'fr'), array_keys($languages));
	pg_assert_same('Türkçe', $languages['tr']['name']);
	pg_assert_same('Deutsch', $languages['de']['name']);
	pg_assert_same('ltr', $languages['de']['dir']);
	pg_assert_same(1, $languages['de']['first_day']);
	pg_assert_same('Español', $languages['es']['name']);
	pg_assert_same('ltr', $languages['es']['dir']);
	pg_assert_same(1, $languages['es']['first_day']);
	pg_assert_same('Français', $languages['fr']['name']);
	pg_assert_same('ltr', $languages['fr']['dir']);
	pg_assert_same(1, $languages['fr']['first_day']);
	pg_assert_same('ltr', $languages['tr']['dir']);
	pg_assert_same(1, $languages['tr']['first_day']);
	pg_assert_same(0, $languages['en']['first_day']);
}

// A language whose wording is not on disk is not offered; English needs none.
function test_software_languages_cut_to_wording()
{
	$dir = pg_test_software_languages_local(array('tr' => ''));
	pg_assert_same(array('en'), array_keys(pg_software_languages($dir)), 'an empty Turkish folder is no wording');
	pg_assert_false(pg_software_language_offered('tr', $dir));
	pg_test_software_languages_cleanup($dir);

	$dir = pg_test_software_languages_local(array('tr' => 'a.json', 'it' => 'a.json'));
	pg_assert_same(array('en', 'tr'), array_keys(pg_software_languages($dir)), 'a folder outside the shipped list is not offered');
	pg_assert_true(pg_software_language_offered('tr', $dir));
	pg_assert_false(pg_software_language_offered('it', $dir));
	pg_test_software_languages_cleanup($dir);
}

function test_software_languages_offered()
{
	pg_assert_true(pg_software_language_offered('en'));
	pg_assert_true(pg_software_language_offered('tr'));
	pg_assert_true(pg_software_language_offered('de'));
	pg_assert_true(pg_software_language_offered('es'));
	pg_assert_true(pg_software_language_offered('fr'));
	pg_assert_false(pg_software_language_offered('it'), 'storable, not offered');
	pg_assert_false(pg_software_language_offered('TR'));
	pg_assert_false(pg_software_language_offered(''));
	pg_assert_false(pg_software_language_offered('undefined'));
	pg_assert_false(pg_software_language_offered('../tr'));
	pg_assert_false(pg_software_language_offered(array('tr')));
}

function test_software_languages_from_header()
{
	pg_assert_same('tr', pg_software_language_from_header('tr-TR,tr;q=0.9,en;q=0.8'));
	pg_assert_same('en', pg_software_language_from_header('en-US,en;q=0.9'));
	pg_assert_same('tr', pg_software_language_from_header('it-IT, tr;q=0.5'), 'the first offered tag');
	pg_assert_same('de', pg_software_language_from_header('de-DE,de;q=0.9,en;q=0.8'));
	pg_assert_same('es', pg_software_language_from_header('es-MX,es;q=0.9,en;q=0.8'));
	pg_assert_same('fr', pg_software_language_from_header('fr-FR,fr;q=0.9,en;q=0.8'));
	pg_assert_same('en', pg_software_language_from_header('it-IT,nl'), 'none offered: English');
	pg_assert_same('en', pg_software_language_from_header(''));
}

function test_software_languages_first_day()
{
	pg_assert_same(1, pg_software_language_first_day('tr'));
	pg_assert_same(1, pg_software_language_first_day('de'));
	pg_assert_same(1, pg_software_language_first_day('es'));
	pg_assert_same(1, pg_software_language_first_day('fr'));
	pg_assert_same(0, pg_software_language_first_day('en'));
	pg_assert_same(1, pg_software_language_first_day('xx'), 'a language outside the shipped list and the CLDR exceptions: Monday, the world\'s default');
}

function test_software_languages_options_html()
{
	$html = pg_software_language_options_html('tr');

	pg_assert_same('<option value="en" lang="en">English</option><option value="tr" selected lang="tr">Türkçe</option><option value="de" lang="de">Deutsch</option><option value="es" lang="es">Español</option><option value="fr" lang="fr">Français</option>', $html);
}

// Every offered code can be stored, and the migration step's ENUM is the
// list of storable codes, English first so the default stays.
function test_software_languages_enum_step()
{
	$codes = pg_software_language_codes();

	pg_assert_same(17, count($codes));
	pg_assert_same('en', $codes[0]);
	pg_assert_same(array(), array_values(array_diff(array_keys(pg_software_language_catalog()), $codes)), 'every shipped language is storable');

	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/migrations/2026.11.0.php');
	pg_assert_contains('upgrade_2026_11_0_software_language_codes();', $source);
	pg_assert_true((bool) preg_match('/install_modify_column\(\'config\', \'software_language\', "ENUM\(([^)]*)\) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT \'en\'"\)/', $source, $enum), 'the step widens the ENUM');
	pg_assert_same("'" . implode("','", $codes) . "'", isset($enum[1]) ? $enum[1] : '', 'the ENUM lists the storable codes');
	pg_assert_false((bool) preg_match('/software_language[^\n]*VARCHAR/i', $source), 'never a VARCHAR');
}

// The places that named English and Turkish one by one read the list.
function test_software_languages_readers()
{
	$router = (string) file_get_contents(PG_FUNCTIONS_DIR . '/router.php');
	pg_assert_contains('pg_software_language_offered($_GET[\'local\'])', $router);
	pg_assert_contains('pg_software_language_from_header(', $router);

	$install = (string) file_get_contents(PG_FUNCTIONS_DIR . '/install/index.php');
	pg_assert_contains('pg_software_language_offered($_GET[\'local\']', $install);
	pg_assert_contains('pg_software_language_from_header(', $install);
	pg_assert_false(strpos($install, "ENUM('en','tr')") !== false, 'the installer adds no two-language ENUM');

	$cli = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/install_cli.php');
	pg_assert_contains('pg_software_language_offered($language', $cli);

	$prep = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/settings/prep.php');
	pg_assert_contains('pg_software_language_options_html(', $prep);
	pg_assert_contains('pg_software_language_setting_selected(', $prep);
	pg_assert_false(strpos($prep, '$software_language != NULL') !== false, 'the select is drawn by the column, not its value');

	$save = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/settings/general.save.php');
	pg_assert_contains('pg_software_language_save_decision(', $save);
	pg_assert_contains('pg_software_languages()', $save);
	pg_assert_contains('pg_software_language_enum_codes(', $save);

	$core = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/core.php');
	pg_assert_contains('pg_software_language_first_day(', $core);
	pg_assert_false(strpos($core, "lang(array('info' => '')) == 'tr'") !== false, 'the week start is a property of the language');
}

// The members of an ENUM column type as SHOW COLUMNS gives it.
function test_software_languages_enum_codes()
{
	pg_assert_same(array('en', 'tr'), pg_software_language_enum_codes("enum('en','tr')"));
	pg_assert_same(array('en', 'tr', 'de'), pg_software_language_enum_codes("ENUM('en','tr','de')"));
	pg_assert_same(array(), pg_software_language_enum_codes('varchar(2)'), 'not an ENUM');
	pg_assert_same(array(), pg_software_language_enum_codes(''));
}

// The Software Language select is drawn by the column, never by its value;
// an empty stored value selects the language the panel runs in.
function test_software_languages_setting_field()
{
	pg_assert_same(null, pg_software_language_setting_selected(array('hostname' => 'x'), '', 'tr'), 'no column, no field');
	pg_assert_same('tr', pg_software_language_setting_selected(array('software_language' => ''), '', 'tr'), 'empty value: config.php default');
	pg_assert_same('de', pg_software_language_setting_selected(array('software_language' => ''), 'de', 'tr'), 'empty value: enforced language');
	pg_assert_same('en', pg_software_language_setting_selected(array('software_language' => null), '', ''), 'nothing set: English');
	pg_assert_same('en', pg_software_language_setting_selected(array('software_language' => 'undefined'), '', ''));
	pg_assert_same('de', pg_software_language_setting_selected(array('software_language' => 'de'), 'tr', 'tr'), 'stored value wins on the screen');
}

// The save writes a code that is offered and listed by the column's own
// ENUM; a code the column cannot hold asks for the upgrade, never ''.
function test_software_languages_save_decision()
{
	$offered = array('en', 'tr', 'de');
	$wide = pg_software_language_codes();

	pg_assert_same('skip', pg_software_language_save_decision(false, 'de', $offered, array()), 'missing column');
	pg_assert_same('skip', pg_software_language_save_decision(true, '', $offered, $wide), 'not posted');
	pg_assert_same('write', pg_software_language_save_decision(true, 'de', $offered, $wide));
	pg_assert_same('upgrade', pg_software_language_save_decision(true, 'de', $offered, array('en', 'tr')), 'a code outside the column list');
	pg_assert_same('not_offered', pg_software_language_save_decision(true, 'fr', $offered, $wide));
	pg_assert_same('not_offered', pg_software_language_save_decision(true, 'xx', $offered, $wide));
}
