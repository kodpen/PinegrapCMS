<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The Workspace's first screen and its tour name a channel command by the
 * name the reader's language has for it: /task, and /görev in Turkish.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function test_workspace_first_texts_name_the_task_command_in_the_readers_language()
{
	foreach (array('home.php', 'tour.php') as $file) {
		$php = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/' . $file);

		preg_match_all("/lang\('((?:[^'\\\\]|\\\\.)*\/(?:gorev|görev|task)\b(?:[^'\\\\]|\\\\.)*)'/u", $php, $match);
		pg_assert_same(1, count($match[1]), $file . ' names the command once');

		$text = stripslashes($match[1][0]);
		pg_assert_contains(' /task', $text, $file);

		$letter = strtolower($text[0]);

		foreach (array('de' => '/task', 'es' => '/task', 'fr' => '/task', 'tr' => '/görev') as $language => $command) {
			$words = json_decode((string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/local/' . $language . '/' . $letter . '.json'), true);
			pg_assert_contains($command, (string) ($words[$text] ?? ''), $file . ' ' . $language);
		}
	}
}
