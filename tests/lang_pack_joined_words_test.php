<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * German, Spanish and French words that the code joins to other words: the
 * schedule of a campaign reads "3 days after the action", and no value has
 * a blank at an end where its English key has none.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/language_map.php');

// The base stands after "before" or "after", so it opens with no
// preposition of its own: "nach aus Aktion", "après depuis l'action".
function test_lang_pack_joined_words_campaign_schedule_base_follows_before_and_after()
{
	$second = array('de' => '/^(aus|ab|von|vom|seit)\b/u', 'es' => '/^(desde|a partir)\b/u', 'fr' => '/^(depuis|à partir|dès)\b/u');

	foreach ($second as $language => $pattern) {
		$map = pg_test_language_map($language);

		foreach (array('from action', 'from calendar event start time', 'from calendar event end time') as $key) {
			pg_assert_same(0, preg_match($pattern, (string) $map[$key]), $language . ': ' . $map['after'] . ' ' . $map[$key]);
		}
	}
}

// Turkish adds some on purpose, where a sentence is put in another order.
function test_lang_pack_joined_words_no_blank_the_key_does_not_have()
{
	foreach (array('de', 'es', 'fr') as $language) {
		$added = array();

		foreach (pg_test_language_map($language) as $key => $value) {
			foreach (array('/^\s/u', '/\s$/u', '/  /') as $pattern) {
				if (preg_match($pattern, (string) $value) && !preg_match($pattern, (string) $key)) {
					$added[] = $key;
				}
			}
		}

		pg_assert_same(array(), $added, $language . ' values with an added blank');
	}
}
