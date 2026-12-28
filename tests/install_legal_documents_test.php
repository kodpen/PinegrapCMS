<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The checkout legal documents of a new site follow its country on every
 * path: a design template, "later", the classic sample site and the command
 * line. Without a country the language's home country decides. A restored
 * backup starts off.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/install_owed.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/legal_documents.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/install_region.php');
require_once(__DIR__ . '/helpers/source_reader.php');

// The owed state of a new site: the content's language, the language chosen at
// the installation and the country named there.
function install_legal_documents_test_owed($content_language, $software_language, $country = '')
{
	$owed = pg_install_owed_new($content_language, array(), 1, true, null);

	$owed['chosen_language'] = pg_install_owed_chosen_language($content_language, $software_language);

	$owed['country'] = pg_install_owed_country($owed, $country);

	return $owed;
}

function install_legal_documents_test_on($content_language, $software_language, $country = '')
{
	return pg_legal_documents_on_for_new_site(pg_install_owed_legal_country(install_legal_documents_test_owed($content_language, $software_language, $country)));
}

// The country named decides, whatever the language: a template or "later" (the content is in
// the chosen language) and the classic sample site (its content is English).
function test_install_legal_documents_follow_the_country_named()
{
	pg_assert_true(install_legal_documents_test_on('tr', 'tr', 'TR'), 'Turkish, Türkiye');
	pg_assert_true(install_legal_documents_test_on('en', 'en', 'TR'), 'English, Türkiye');
	pg_assert_true(install_legal_documents_test_on('de', 'de', ' tr '), 'German, Türkiye, any case');
	pg_assert_true(install_legal_documents_test_on('en', 'de', 'TR'), 'the classic sample site for Türkiye');

	pg_assert_false(install_legal_documents_test_on('tr', 'tr', 'DE'), 'Turkish, Germany');
	pg_assert_false(install_legal_documents_test_on('tr', 'tr', 'CY'), 'Turkish, Cyprus');
	pg_assert_false(install_legal_documents_test_on('en', 'tr', 'DK'), 'the classic sample site in Turkish for Denmark');
	pg_assert_false(install_legal_documents_test_on('en', 'en', 'US'), 'English, the United States');
}

// The switch and the region never disagree: both ask pg_install_region_country(). A country the
// list does not hold counts as none.
function test_install_legal_documents_country_is_the_regions()
{
	foreach (array('tr', 'en', 'de', 'es', 'fr') as $language) {
		foreach (array('', 'TR', 'DE', 'XX', 'JP') as $country) {
			$region = pg_install_region_for_country(pg_install_region_country($language, $country));

			pg_assert_same($region['country'], pg_install_owed_legal_country(install_legal_documents_test_owed($language, $language, $country)), $language . ' ' . $country);
			pg_assert_same($region['country'] === 'TR', install_legal_documents_test_on($language, $language, $country), $language . ' ' . $country);
		}
	}
}

// Without a country the language's home country decides, on every path.
function test_install_legal_documents_turkish_on_every_path()
{
	pg_assert_true(install_legal_documents_test_on('tr', 'tr'), 'a template or "later" in Turkish');
	pg_assert_true(install_legal_documents_test_on('en', 'tr'), 'the classic sample site in Turkish, on the screen');
	pg_assert_true(install_legal_documents_test_on('en', 'tr'), 'PG_INSTALL_STARTER=turkish_default (english_default, language tr)');
	pg_assert_true(install_legal_documents_test_on('en', ' TR '), 'english_default with PG_INSTALL_LANGUAGE=tr, any case');
}

function test_install_legal_documents_english_stays_off()
{
	pg_assert_false(install_legal_documents_test_on('en', 'en'), 'the classic sample site in English');
	pg_assert_false(install_legal_documents_test_on('en', ''), 'no language posted: the folder decides');
}

// A restored backup has no starter language: nothing is owed, whatever the
// form's language says.
function test_install_legal_documents_backup_stays_off()
{
	pg_assert_same('', pg_install_owed_chosen_language('', 'tr'), 'a backup has no chosen language');
	pg_assert_false(install_legal_documents_test_on('', 'tr'), 'a backup installed with Turkish');
	pg_assert_same('', pg_install_owed_country(pg_install_owed_new('', array(), 1, true, null), 'TR'), 'a backup has no country named');
	pg_assert_false(install_legal_documents_test_on('', 'tr', 'TR'), 'a backup posted with Türkiye');
	pg_assert_same(array('admin_dashboard'), pg_install_owed_pending(install_legal_documents_test_owed('', 'tr')), 'a backup owes no legal documents step');
}

// Only the legal step reads the chosen language; the other owed steps keep
// the content's language.
function test_install_legal_documents_other_steps_keep_the_content_language()
{
	$owed = install_legal_documents_test_owed('en', 'tr');

	pg_assert_same('en', $owed['language'], 'the classic folder keeps English for its other steps');
	pg_assert_same('tr', pg_install_owed_legal_language($owed), 'the legal step reads Turkish');
}

// A state kept by an older package, without the country or the chosen
// language, reads the home country of the language it has.
function test_install_legal_documents_old_state_reads_the_content_language()
{
	$owed = pg_install_owed_new('tr', array(), 1, true, null);

	pg_assert_same('tr', pg_install_owed_legal_language($owed), 'an old Turkish state');
	pg_assert_same('', pg_install_owed_legal_language(array()), 'no state');

	pg_assert_same('TR', pg_install_owed_legal_country($owed), 'an old Turkish state');
	pg_assert_same('TR', pg_install_owed_legal_country(array('language' => 'en', 'chosen_language' => 'tr')), 'an old classic state in Turkish');
	pg_assert_same('US', pg_install_owed_legal_country(array('language' => 'en')), 'an old English state');
	pg_assert_same('', pg_install_owed_legal_country(array()), 'no state');
	pg_assert_same('', pg_install_owed_legal_country(null), 'nothing');
}

// The installer writes the chosen language and the country with the owed
// state, from the form, and the step asks with the country.
function test_install_legal_documents_installer_wiring()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/install/index.php');

	pg_assert_contains("\$install_restore['owed']['chosen_language'] = pg_install_owed_chosen_language(\$install_new_site_language, (string) \$liveform->get_field_value('default_software_language'));", $source, 'the installer keeps the chosen language');

	pg_assert_contains("\$install_restore['owed']['country'] = pg_install_owed_country(\$install_restore['owed'], \$install_country);", $source, 'and the country named');

	pg_assert_contains('pg_legal_documents_on_for_new_site(pg_install_owed_legal_country($owed))', pg_test_function_source('pg_install_owed_step'), 'the step asks with the country');
}
