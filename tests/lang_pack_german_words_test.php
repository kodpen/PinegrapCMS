<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The German panel's wordings (includes/local/de) that once said something
 * else on their screen, bent a joined name wrongly or put "ago" last.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function lang_pack_german_words_all()
{
	static $wording = null;

	if ($wording === null) {
		$wording = array();

		foreach (glob(PG_FUNCTIONS_DIR . '/includes/local/de/*.json') as $file) {
			$wording += (array) json_decode((string) file_get_contents($file), true);
		}
	}

	return $wording;
}

function test_lang_pack_german_labels_say_what_their_screen_means()
{
	$wording = lang_pack_german_words_all();

	foreach (array(
		'All Offers' => 'Alle Aktionen',
		'Sales line' => 'Verkaufsweg',
		'No box' => 'Kein Postfach',
		'Quarter' => 'Quartal',
		'Petrol' => 'Petrol',
		'Break before' => 'Pause davor',
		'Add a country code' => 'Ländercode hinzufügen',
		'Jobs' => 'Jobs',
		'Theme' => 'Theme',
	) as $key => $german) {
		pg_assert_same($german, $wording[$key] ?? null, $key);
	}
}

function test_lang_pack_german_has_one_word_for_a_return_invoice()
{
	foreach (lang_pack_german_words_all() as $key => $german) {
		if (stripos($key, 'return invoice') !== false) {
			pg_assert_same(0, preg_match('/Rückrechnung|Rücksendungsrechnung|Rücksenderechnung/u', $german), $key);
		}
	}
}

function test_lang_pack_german_leaves_a_joined_name_in_its_own_form()
{
	$wording = lang_pack_german_words_all();

	// "Automatischer Dialog erstellen" and "Mehr zu Geplante Aufgaben" bend
	// the name wrongly: it stands after a colon or in quotation marks.
	pg_assert_same('Neu: {var:1}', $wording['Create {var:1}'] ?? null);
	pg_assert_same('Mehr zu „{var:1}“', $wording['More for {var:1}'] ?? null);
	pg_assert_same('{var:1}-Anwendung einrichten', $wording['Set up the {var:1} application'] ?? null);
}
