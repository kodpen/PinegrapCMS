<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests that a sentence which sends the reader to a button or a choice by
 * its name quotes, in Turkish, the name the screen draws. The sentence and
 * the button are two language keys, so one can be reworded alone and the
 * reader then looks for a button that is not there.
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

function test_turkish_sentences_quote_the_button_as_drawn()
{
	$map = pg_test_language_map();
	$buttons = array('Make a task of it', 'Near me', 'Ask for a viewing', 'When empty, write', 'None');
	$found = array();
	$wrong = array();

	foreach ($map as $english => $turkish) {
		foreach ($buttons as $button) {
			if (!preg_match('/["“]' . preg_quote($button, '/') . '["”]/u', (string) $english)) {
				continue;
			}

			$found[$button] = true;

			if (!preg_match('/["“]' . preg_quote($map[$button], '/') . '["”]/u', $turkish)) {
				$wrong[] = $button . ': ' . $turkish;
			}
		}
	}

	pg_assert_same($buttons, array_values(array_filter($buttons, function ($button) use ($found) {
		return isset($found[$button]);
	})), 'each of them is named in a sentence');
	pg_assert_same(array(), $wrong);
}
