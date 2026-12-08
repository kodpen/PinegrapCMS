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

function chat_composer_source($file)
{
	return (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);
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
