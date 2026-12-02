<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The talk's back arrow on the panel's chat page (.pg-chat-back) is a
 * phone's only: wider, the list stands beside the talk. The head button
 * rule (#pg-chat-root .pg-chat-head-btn, display: inline-flex) comes later
 * in the page's styles with the same weight, so the hide and the phone's
 * show carry both classes. The styles are printed by
 * pg_chat_render_page(), so its source is pinned.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function test_chat_page_back_arrow_is_a_phones_only()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/chat.php');

	$hide = strpos($source, '#pg-chat-root .pg-chat-head-btn.pg-chat-back { display: none; }');
	$media = strpos($source, '@media (max-width: 575.98px)', (int) $hide);
	$show = strpos($source, '#pg-chat-root .pg-chat-head-btn.pg-chat-back { display: inline-flex; }', (int) $media);
	$head = strpos($source, '#pg-chat-root .pg-chat-head-btn { display: inline-flex;');

	pg_assert_true($hide !== false, 'the back arrow is hidden with a rule that outweighs the head button rule');
	pg_assert_true($media !== false && $show !== false, 'below 576 px the back arrow shows again with the same weight');
	pg_assert_true($head !== false && $head > $hide, 'the head button rule still comes later, so only the weight keeps the arrow hidden');
	pg_assert_true(strpos($source, '#pg-chat-root .pg-chat-back { display: none; }') === false, 'no lighter hide is left to be overridden');
}
