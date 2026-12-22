<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Source checks for the two chat composers, the site bubble
 * (chat_site.src.js and its hand-kept chat_site.min.js) and the panel's
 * chat page (assets/js/chat_backend.src.js): what Enter sends and when. A
 * unit test cannot type into the page, so these pin the source.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/source_reader.php');

function chat_composer_source($file)
{
	return (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);
}

// The composer's Enter handler: from the textarea's keydown listener to the
// end of its statement.
function chat_composer_keydown($file)
{
	$source = chat_composer_source($file);
	$start = strpos($source, "textarea.addEventListener('keydown'");
	if ($start === false) {
		return '';
	}
	$end = strpos($source, '});', $start);

	return $end === false ? '' : substr($source, $start, $end - $start);
}

function test_chat_composer_enter_waits_for_ime_composition()
{
	foreach (array('chat_site.src.js', 'assets/js/chat_backend.src.js') as $file) {
		$keydown = chat_composer_keydown($file);
		pg_assert_contains('event.isComposing || event.keyCode === 229', $keydown, $file . ': Enter that confirms an IME composition does not send');
		pg_assert_true(strpos($keydown, 'event.isComposing') < strpos($keydown, 'sendCurrent()'), $file . ': the composition is checked before the send');
	}

	$min = chat_composer_source('chat_site.min.js');
	pg_assert_contains('V.addEventListener("keydown",function(e){e.isComposing||229===e.keyCode||"Enter"!==e.key', $min, 'chat_site.min.js waits for the composition too');
}

// One body of a function in a script, from its declaration to the next
// function declared at the same indent.
function chat_composer_function($file, $name, $indent = '    ')
{
	$source = chat_composer_source($file);
	$start = strpos($source, "\n" . $indent . 'function ' . $name . '(');
	if ($start === false) {
		return '';
	}
	$end = strpos($source, "\n" . $indent . 'function ', $start + 1);

	return $end === false ? substr($source, $start) : substr($source, $start, $end - $start);
}

function test_chat_composer_sends_once_while_a_send_runs()
{
	$send = chat_composer_function('chat_site.src.js', 'sendMessage');
	pg_assert_contains("if (state.sending) {", $send, 'the bubble sends nothing while a send runs');
	pg_assert_true(strpos($send, 'state.sending = true;') < strpos($send, 'memberSend(body)'), 'the bubble marks the send before either path');
	pg_assert_contains('state.sending = false;', $send, 'the visitor\'s send answer frees the composer');
	pg_assert_contains('state.sending = false;', chat_composer_function('chat_site.src.js', 'memberSend'), 'the member\'s send answer frees the composer');

	$min = chat_composer_source('chat_site.min.js');
	pg_assert_contains('function et(e){if(!o.sending){o.sending=!0;', $min, 'chat_site.min.js sends once');
	pg_assert_contains('de("chat_send",t,function(e){o.sending=!1,', $min, 'chat_site.min.js frees the member composer');
	pg_assert_contains('function(t){if(o.sending=!1,$.disabled=!1,', $min, 'chat_site.min.js frees the visitor composer');

	$panel = chat_composer_function('assets/js/chat_backend.src.js', 'sendCurrent', '        ');
	pg_assert_contains("if (body_text === '' || sending || state.conversation.gone) {", $panel, 'the panel sends nothing while a send runs');
	pg_assert_true(substr_count($panel, 'sending = false;') >= 2, 'the panel frees the composer on the answer and on a failure');
}

function test_chat_bubble_text_area_keeps_the_server_limit()
{
	$chat = chat_composer_source('chat.php');
	$start = strpos($chat, 'function pg_chat_render_site_widget(');
	pg_assert_true($start !== false, 'the site widget is drawn by chat.php');
	pg_assert_contains("'max_length' => pg_chat_max_length(),", substr($chat, $start, 8000), 'the bubble is told the longest message the server takes');

	pg_assert_contains('textarea.maxLength = config.max_length || 2000;', chat_composer_source('chat_site.src.js'), 'the bubble\'s text area stops at that length');
	pg_assert_contains('V.rows=1,V.maxLength=a.max_length||2e3;', chat_composer_source('chat_site.min.js'), 'chat_site.min.js stops at that length');
}
