<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * lang('Open') is the word for a state (an open queue, an open invoice): in
 * most languages it is an adjective ("Abierto", "Açık"). A button or a link
 * that opens something says lang('Open it'), the verb.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function test_open_button_says_the_verb_in_markup()
{
	$files = array_merge(glob(PG_FUNCTIONS_DIR . '/*.php'), glob(PG_FUNCTIONS_DIR . '/includes/{fn,workspace,erp,settings,forms,panel}/*.php', GLOB_BRACE));
	$found = array();

	foreach ($files as $file) {
		foreach (file($file) as $index => $line) {
			if (preg_match('~<(a|button)\b(?:(?!</\1>).)*lang\(\'Open\'\)\)? \. \'</\1>~', $line)) {
				$found[] = basename($file) . ':' . ($index + 1);
			}
		}
	}

	pg_assert_same(array(), $found);
}

// The words a script or a message builds its button from.
function test_open_button_says_the_verb_in_word_lists()
{
	$places = array(
		'includes/workspace/notes.php'               => "~'cn_open'\s+=> lang\('Open it'\)~",
		'includes/workspace/note_lock_screen.php'    => "~'nlock_open'\s+=> lang\('Open it'\)~",
		'includes/dashboard/v2/cards/starthere.php'  => "~'open'\s+=> lang\('Open it'\)~",
	);

	foreach ($places as $file => $pattern) {
		pg_assert_same(1, preg_match($pattern, (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file)), $file);
	}

	pg_assert_same(0, substr_count((string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/notify_channels.php'), "lang('Open')"), 'the button of a message');
}

function test_open_button_verb_in_spanish()
{
	$wording = json_decode((string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/local/es/o.json'), true);

	pg_assert_same('Abierto', $wording['Open'] ?? null);
	pg_assert_same('Abrir', $wording['Open it'] ?? null);
}
