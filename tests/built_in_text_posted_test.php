<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A settings form drawn with the software's own text and saved after the
 * panel's language was switched: an untouched text stays the built-in one,
 * a text somebody chose is kept, and a stored one is never changed unasked
 * (pg_built_in_text_posted(), Settings > Communication > SMS messages).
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

// What the SMS Messages card posts when it was drawn in a language and
// nobody touched it: every box holds its own text or the built-in one.
function built_in_text_test_post($language, $settings = null)
{
	return pg_tr_hold_language($language, function () use ($settings, $language) {
		$settings = pg_sms_message_normalize($settings);
		$post = array('sms_msg_card' => '1', 'sms_msg_language' => $language, 'sms_mkt_label' => pg_sms_marketing_label_default());

		foreach (pg_sms_message_events() as $event => $definition) {
			$post['sms_msg_' . $event . '_text'] = ($settings[$event]['text'] !== '') ? $settings[$event]['text'] : $definition['text'];
		}

		return $post;
	});
}

function built_in_text_test_save($language, $post, $before = null)
{
	return pg_tr_hold_language($language, function () use ($post, $before) {
		return pg_sms_message_settings_decide($post, pg_sms_message_normalize($before));
	});
}

// Every pair of the panel's languages, English, Spanish and French included:
// drawn in one, saved in another, nothing touched, nothing stored.
function test_built_in_text_posted_untouched_sms_card_in_every_language()
{
	$empty = pg_sms_message_normalize(null);
	$codes = array_keys(pg_software_languages());

	pg_assert_same(array(), array_values(array_diff(array('en', 'tr', 'de', 'es', 'fr'), $codes)), 'the languages of the panel');

	foreach ($codes as $drawn) {
		$post = built_in_text_test_post($drawn);

		foreach ($codes as $saving) {
			$decision = built_in_text_test_save($saving, $post);
			pg_assert_same($empty, $decision['events'], $drawn . ' > ' . $saving);
			pg_assert_false($decision['changed'], $drawn . ' > ' . $saving);

			$marketing = pg_tr_hold_language($saving, function () use ($post) {
				return pg_sms_marketing_settings_decide($post, pg_sms_marketing_normalize(null));
			});
			pg_assert_same('', $marketing['marketing']['label'], 'label ' . $drawn . ' > ' . $saving);
			pg_assert_false($marketing['changed'], 'label ' . $drawn . ' > ' . $saving);
		}
	}
}

// A browser posts CRLF; spaces round the text are nobody's change either.
function test_built_in_text_posted_line_ends_and_spaces()
{
	$post = built_in_text_test_post('en');

	foreach ($post as $name => $value) {
		if (substr($name, -5) === '_text') {
			$post[$name] = ' ' . $value . "  \r\n";
		}
	}

	$decision = built_in_text_test_save('de', $post);
	pg_assert_same(pg_sms_message_normalize(null), $decision['events']);
}

// An edited text is the shop's own whichever language it began in.
function test_built_in_text_posted_edited_text_is_kept()
{
	$post = built_in_text_test_post('fr');
	$post['sms_msg_order_delivered_text'] .= ' Merci !';

	$decision = built_in_text_test_save('de', $post);
	pg_assert_same($post['sms_msg_order_delivered_text'], $decision['events']['order_delivered']['text']);
	pg_assert_same('', $decision['events']['order_shipped']['text']);
}

// Another language's built-in text put in by hand is a choice; so is one from
// a form that names no language, or one the panel does not offer (removed
// since, or never there).
function test_built_in_text_posted_other_language_by_hand()
{
	$turkish = built_in_text_test_post('tr');

	foreach (array('de', '', 'xx', '../tr', array('tr')) as $drawn) {
		$post = $turkish;
		$post['sms_msg_language'] = $drawn;
		$decision = built_in_text_test_save('de', $post);
		pg_assert_same($turkish['sms_msg_order_received_text'], $decision['events']['order_received']['text'], json_encode($drawn));
		pg_assert_same(array(), $decision['marks'], json_encode($drawn));
	}
}

// A built-in text already stored as the shop's own is offered back, never
// taken away by a save that did not touch it, whatever the languages are.
function test_built_in_text_posted_stored_text_is_not_changed_unasked()
{
	$turkish = built_in_text_test_post('tr');
	$stored = array('events' => array('order_received' => array('on' => true, 'text' => $turkish['sms_msg_order_received_text'])));

	foreach (array(array('de', 'de'), array('tr', 'de'), array('de', 'tr'), array('tr', 'tr')) as $pair) {
		$post = built_in_text_test_post($pair[0], $stored);
		$post['sms_msg_order_received_on'] = '1';
		$decision = built_in_text_test_save($pair[1], $post, $stored);
		pg_assert_same($turkish['sms_msg_order_received_text'], $decision['events']['order_received']['text'], implode(' > ', $pair));
		pg_assert_false($decision['changed'], implode(' > ', $pair));
	}

	// Emptied, as the note says: the built-in one again.
	$post['sms_msg_order_received_text'] = '';
	pg_assert_same('', built_in_text_test_save('de', $post, $stored)['events']['order_received']['text']);

	$label = $turkish['sms_mkt_label'];
	$marketing = pg_tr_hold_language('de', function () use ($label) {
		return pg_sms_marketing_settings_decide(array('sms_msg_card' => '1', 'sms_msg_language' => 'tr', 'sms_mkt_label' => $label), array('label' => $label));
	});
	pg_assert_same($label, $marketing['marketing']['label']);
	pg_assert_false($marketing['changed']);
}

// The note under a box: only for a stored text that is, word for word, a
// built-in one of some language.
function test_built_in_text_posted_note()
{
	$turkish = built_in_text_test_post('tr');
	$english = built_in_text_test_post('en');

	pg_assert_contains('form-text', pg_built_in_text_note($turkish['sms_msg_order_received_text'], $english['sms_msg_order_received_text']));
	pg_assert_contains('form-text', pg_built_in_text_note($english['sms_msg_order_received_text'], $english['sms_msg_order_received_text']));
	pg_assert_same('', pg_built_in_text_note('', $english['sms_msg_order_received_text']), 'nothing stored');
	pg_assert_same('', pg_built_in_text_note('Danke, ^^name^^!', $english['sms_msg_order_received_text']), 'the shop\'s own');
}

// The card names the language it is drawn in.
function test_built_in_text_posted_form_names_its_language()
{
	$html = pg_tr_hold_language('de', function () {
		return pg_sms_message_language_field();
	});

	pg_assert_contains('name="sms_msg_language" value="de"', $html);
	pg_assert_contains('pg_sms_message_language_field()', pg_test_function_source('pg_sms_message_settings_fields'));
}

// One word of a language is read without loading the language.
function test_built_in_text_posted_wording_of_one_language()
{
	pg_assert_same('Tanıtım, kampanya ve bilgilendirme mesajıdır.', pg_lang_wording('This is a promotion, campaign and information message.', 'tr'));
	pg_assert_same('This is a promotion, campaign and information message.', pg_lang_wording('This is a promotion, campaign and information message.', 'en'));
	pg_assert_same('Not a text of the software 7c1', pg_lang_wording('Not a text of the software 7c1', 'de'), 'a text the language does not have is drawn in English');
}
