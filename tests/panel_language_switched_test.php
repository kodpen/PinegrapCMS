<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The panel's language is switched while a team works in it: a form drawn in
 * the language before, a word stored in it and a mail to somebody outside the
 * panel are still told apart, found and worded in the reader's language.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/approval_guests.php');

// Settings opened in Turkish and saved after the panel went to German: the
// built-in contract nobody touched is not the shop's own text.
function test_panel_language_switched_legal_template()
{
	$turkish = pg_legal_document_default_template('contract', 'tr');
	$posted = str_replace("\n", "\r\n", $turkish);

	pg_assert_same('', pg_legal_document_template_posted('contract', $posted, 'tr', 'de'), 'drawn in Turkish, saved in German');
	pg_assert_same('', pg_legal_document_template_posted('contract', $posted, 'tr', 'tr'), 'no switch');
	pg_assert_same('', pg_legal_document_template_posted('contract', $posted, '', 'tr'), 'a form without the language it was drawn in');
	pg_assert_same('', pg_legal_document_template_posted('contract', '  ', 'tr', 'de'), 'a cleared template');

	$own = trim(str_replace("\r\n", "\n", $turkish)) . "\n<p>MERSİS</p>";
	pg_assert_same($own, pg_legal_document_template_posted('contract', str_replace("\n", "\r\n", $own), 'tr', 'de'), 'an edited template is the shop\'s own');

	// English pasted by hand into a Turkish panel's form was never drawn there.
	$english = trim(pg_legal_document_default_template('contract', 'en'));
	pg_assert_same($english, pg_legal_document_template_posted('contract', $english, 'tr', 'tr'), 'another language\'s built-in text chosen by hand is kept');

	pg_assert_contains('name="ecommerce_legal_templates_language"', pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/settings/privacy.php'), 'the form names the language it was drawn in');
	pg_assert_contains("post_value('ecommerce_legal_templates_language')", pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/settings/privacy.save.php'), 'the save reads it');
}

// Somebody outside the team who is asked to approve reads the site's
// language, not that of the member who asks.
function test_panel_language_switched_approval_guest_mail()
{
	$site = pg_tr_source_language();
	$panel = ($site === 'tr') ? 'de' : 'tr';
	$words = function () {
		return ws_approval_guest_mail_words(array('name' => 'Ayşe'), 'Can', 'Acme', 'Logo', 'Two drafts', 'https://example.com/a', 1760900000);
	};
	$expected = pg_tr_hold_language($site, $words);

	pg_assert_same($expected, pg_tr_hold_language($panel, $words), 'the site\'s language whatever the panel speaks');
	pg_assert_contains(lang(array('string' => 'Hello {var:1},', 'vars' => 'Ayşe', 'language' => $site)), $expected['body'], 'worded');
	pg_assert_contains("Logo\n\nTwo drafts", $expected['body'], 'the title and the details');
	pg_assert_contains('https://example.com/a', $expected['body'], 'the link');
	pg_assert_contains('ws_approval_guest_mail_words(', pg_test_function_source('ws_approval_guest_mail'), 'the mail takes them');
}

// The approver of a prototype is outside the panel too; a designer or the
// general job sends the mail.
function test_panel_language_switched_prototype_mails()
{
	$site = pg_tr_source_language();
	$panel = ($site === 'tr') ? 'de' : 'tr';
	$mails = array(
		'the answer'   => function () { return pg_proto_answer_mail_words('Ayşe', 'Acme', 2, 'https://example.com/p'); },
		'the reminder' => function () { return pg_proto_reminder_mail_words('Ayşe', 'Acme', '2026-12-30', 2, 'https://example.com/p'); },
	);

	foreach ($mails as $name => $words) {
		pg_assert_same(pg_tr_hold_language($site, $words), pg_tr_hold_language($panel, $words), $name);
	}
}
