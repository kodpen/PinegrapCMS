<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests that an application to a programme is called an application in every
 * text of the application review desk, and that its bare word is not read
 * from the key of connected software.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function pg_test_application_word_sources()
{
	$root = dirname(__DIR__) . '/pinegrap/';
	$files = array_merge(
		glob($root . 'includes/fn/application_*.php'),
		array($root . 'edit_application_program.php', $root . 'view_application_programs.php', $root . 'application_juror.php', $root . 'application_fix.php', $root . 'my_reviews.php')
	);
	$sources = array();

	foreach ($files as $file) {
		$sources[basename($file)] = (string) file_get_contents($file);
	}

	return $sources;
}

function test_application_word_no_text_says_entry()
{
	$found = array();
	$texts = 0;

	foreach (pg_test_application_word_sources() as $name => $source) {
		preg_match_all('/(?:\blang\(\s*|\'string\'\s*=>\s*)\'((?:[^\'\\\\]|\\\\.)*)\'/', $source, $matches);

		foreach ($matches[1] as $text) {
			$texts++;

			if (preg_match('/\bentr(?:y|ies)\b/i', $text)) {
				$found[] = $name . ': ' . $text;
			}
		}
	}

	pg_assert_same(true, $texts > 200, 'the texts are read');
	pg_assert_same(array(), $found, 'an application is never called an entry');
}

function test_application_word_bare_word_is_not_connected_software()
{
	$sources = pg_test_application_word_sources();

	foreach (array('audit_view.php', 'privacy.php', 'privacy_export.php') as $name) {
		$sources[$name] = (string) file_get_contents(dirname(__DIR__) . '/pinegrap/includes/fn/' . $name);
	}

	$word = "(lang(array('string' => 'Application (to a programme)', 'if_known' => true)) ?? lang('Application'))";
	$words = "(lang(array('string' => 'Applications (to a programme)', 'if_known' => true)) ?? lang('Applications'))";

	pg_assert_contains("'application_entry'   => " . $word, $sources['audit_view.php'], 'the record name of the audit trail');
	pg_assert_contains('pg_submitted_form_status_card(' . $word, $sources['application_programs.php'], 'the card on Edit Submitted Form');
	pg_assert_contains("\$ap_tab('entries', " . $words, $sources['edit_application_program.php'], 'the tab');
	pg_assert_contains("'application_entries'          => " . $words, $sources['privacy.php'], 'the erase list');
	pg_assert_contains("'applications'       => " . $words, $sources['privacy_export.php'], 'the export of a person');

	foreach ($sources as $name => $source) {
		if (in_array($name, array('audit_view.php', 'privacy.php', 'privacy_export.php'), true)) {
			continue;
		}

		pg_assert_same(0, preg_match_all('/(?<!\?\? )lang\(\'Applications?\'\)/', $source), $name . ' reads the software word nowhere on its own');
	}
}

function test_application_word_in_each_language()
{
	$words = array(
		'tr' => array('Başvuru', 'Başvurular'),
		'de' => array('Bewerbung', 'Bewerbungen'),
		'es' => array('Solicitud', 'Solicitudes'),
		'fr' => array('Candidature', 'Candidatures'),
	);

	foreach ($words as $language => $pair) {
		pg_assert_same($pair[0], lang(array('string' => 'Application (to a programme)', 'language' => $language)), $language . ' one');
		pg_assert_same($pair[1], lang(array('string' => 'Applications (to a programme)', 'language' => $language)), $language . ' many');
		pg_assert_contains($pair[1], lang(array('string' => 'No shortlist yet: apply the cut on the Applications tab, or show the whole round.', 'language' => $language)), $language . ': the hint names the tab by its label');
	}

	pg_assert_same(null, lang(array('string' => 'Application (to a programme)', 'language' => 'en', 'if_known' => true)), 'English falls back to the plain word');
}

// A review that was begun is not the word of a starting date.
function test_application_word_started_review()
{
	$key = "(lang(array('string' => 'Started (a review)', 'if_known' => true)) ?? lang('Started'))";

	foreach (array('/includes/fn/application_my_reviews.php', '/includes/fn/application_report.php', '/edit_application_program.php') as $file) {
		$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . $file);

		pg_assert_same(1, substr_count($source, $key), $file);
		pg_assert_same(1, substr_count($source, "lang('Started')"), $file . ': nowhere by itself');
	}

	foreach (array('tr' => 'Başlandı', 'de' => 'Begonnen', 'es' => 'Empezada', 'fr' => 'Commencée') as $language => $word) {
		pg_assert_same($word, lang(array('string' => 'Started (a review)', 'language' => $language)), $language);
	}
}
