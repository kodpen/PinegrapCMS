<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for faults found in the translations an assistant's job writes
 * (includes/workspace/assist_translation.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');

function test_workspace_assist_translation_hunt_blank_text_refused()
{
	// A translation of nothing but a space PHP's trim() does not know (an
	// ideographic or no-break space, a zero-width space) passed the store's
	// check and hid the text on the live page in that language.
	pg_tr_load();

	foreach (array("\u{3000}", "\u{00a0}", "\u{200b}", " \u{3000}\u{200b} ", '<b>&nbsp;</b>') as $blank) {
		pg_assert_same('empty', ws_assist_tr_text_error('Hello', $blank, 'text'), 'a blank text: ' . json_encode($blank));
	}

	pg_assert_same('empty', ws_assist_tr_text_error('Hi <b>you</b>', "<b>\u{3000}</b>", 'inline'), 'only blank inside the markup');
	pg_assert_same('', ws_assist_tr_text_error('Hello', "Merhaba\u{3000}dünya", 'text'), 'a blank inside words is kept');
	pg_assert_same('', ws_assist_tr_text_error("\u{00a0}", "\u{00a0}", 'text'), 'a blank source may stay blank');
	pg_assert_same('placeholders', ws_assist_tr_text_error('Hello {name}', 'Merhaba', 'text'), 'the store\'s own check still runs');
	pg_assert_same('', ws_assist_tr_text_error('Hello {name}', 'Merhaba {name}', 'text'));
}
