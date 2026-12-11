<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The checkout legal documents of a new site follow the language chosen at
 * the installation on every path: a design template, "later", the classic
 * sample site and the command line. A restored backup starts off.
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
require_once(__DIR__ . '/helpers/source_reader.php');

// The owed state of a new site: the content's language and the language
// chosen at the installation.
function install_legal_documents_test_owed($content_language, $software_language)
{
	$owed = pg_install_owed_new($content_language, array(), 1, true, null);

	$owed['chosen_language'] = pg_install_owed_chosen_language($content_language, $software_language);

	return $owed;
}

function install_legal_documents_test_on($content_language, $software_language)
{
	return pg_legal_documents_on_for_new_site(pg_install_owed_legal_language(install_legal_documents_test_owed($content_language, $software_language)));
}

// A template or "later" writes its words in the chosen language; the classic
// sample site and the command line load the English folder whatever the
// language. Turkish switches the documents on on each of them.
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

// A state kept before the chosen language was written reads the content's
// language, as it did.
function test_install_legal_documents_old_state_reads_the_content_language()
{
	$owed = pg_install_owed_new('tr', array(), 1, true, null);

	pg_assert_same('tr', pg_install_owed_legal_language($owed), 'an old Turkish state');
	pg_assert_same('', pg_install_owed_legal_language(array()), 'no state');
}

// The installer writes the chosen language with the owed state, from the
// form's software language, and the step asks with it.
function test_install_legal_documents_installer_wiring()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/install/index.php');

	pg_assert_contains("\$install_restore['owed']['chosen_language'] = pg_install_owed_chosen_language(\$install_new_site_language, (string) \$liveform->get_field_value('default_software_language'));", $source, 'the installer keeps the chosen language');

	pg_assert_contains('pg_legal_documents_on_for_new_site(pg_install_owed_legal_language($owed))', pg_test_function_source('pg_install_owed_step'), 'the step asks with the chosen language');
}
