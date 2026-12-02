<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Contrast of the panel chat window: the read ticks on the theme's inks,
 * the active tab and the switched-on emoji
 * button on the primary emphasis ink, the send button on the accent ink.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function chat_window_contrast_source()
{
	return (string) file_get_contents(dirname(__DIR__) . '/pinegrap/chat.php');
}

// The rule body of one #pg-chat-root selector, or '' when missing.
function chat_window_contrast_rule($source, $selector)
{
	if (preg_match('/^\s*#pg-chat-root ' . preg_quote($selector, '/') . ' \{([^}]*)\}/m', $source, $match) !== 1) {
		return '';
	}

	return $match[1];
}

// The lines are a Workspace channel's (.ws-msg): the read ticks beside the
// time take the theme's secondary and primary emphasis inks, no fixed
// colour that one of the two themes cannot carry.
function test_chat_window_contrast_ticks()
{
	$source = chat_window_contrast_source();

	pg_assert_contains('color: var(--pg-fg-2)', chat_window_contrast_rule($source, '.pg-chat-tick'), 'read tick reads the secondary ink');
	pg_assert_contains('color: var(--pg-primary-fg-emphasis)', chat_window_contrast_rule($source, '.pg-chat-tick-seen'), 'seen tick reads the emphasis ink');
	pg_assert_same('', chat_window_contrast_rule($source, '.pg-chat-bubble-me'), 'no own bubble on a fixed gradient');
}

// The active tab and the switched-on emoji button read the emphasis ink,
// the send button the accent ink.
function test_chat_window_contrast_inks()
{
	$source = chat_window_contrast_source();

	foreach (array('.pg-chat-tool.pg-chat-tool-on') as $selector) {
		pg_assert_true(strpos(chat_window_contrast_rule($source, $selector), 'color: var(--pg-primary-fg-emphasis)') !== false,
			$selector . ' reads the primary emphasis ink');
	}

	$send = chat_window_contrast_rule($source, '.pg-chat-send');
	pg_assert_true(strpos($send, 'background: var(--pg-primary)') !== false, 'send button keeps the primary fill');
	pg_assert_true(strpos($send, 'color: var(--pg-on-accent)') !== false, 'send icon reads the accent ink');
}
