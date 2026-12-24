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

// A built-in word that was stored is known in every language it could have
// been stored in.
function test_panel_language_switched_wordings()
{
	$words = pg_lang_wordings('UNKNOWN');

	pg_assert_same('UNKNOWN', $words[0], 'the English key first');

	foreach (array('tr' => 'BİLİNMEYEN', 'de' => 'UNBEKANNT') as $code => $word) {
		pg_assert_true(in_array($word, $words, true), $code);
	}

	pg_assert_same($words, array_values(array_unique($words)), 'each once');

	// Read from the word's own line, the same as lang() words it.
	foreach (array('That till or bank account is not active.', 'The routine\'s daily run allowance is used up.', 'Show "{var:1}"') as $key) {
		foreach (array('tr', 'de') as $code) {
			$word = lang(array('string' => $key, 'language' => $code, 'if_known' => true));
			pg_assert_true(($word === null) || in_array($word, pg_lang_wordings($key), true), $code . ': ' . $key);
		}
	}

	$shard = pg_lang_file_encode(array('A "b" \\ c/d' => 'x, "y"', 'Ab' => 'son'));
	pg_assert_same('x, "y"', pg_lang_shard_wording($shard, 'A "b" \\ c/d'), 'an escaped key and value');
	pg_assert_same('son', pg_lang_shard_wording($shard, 'Ab'), 'the last line');
	pg_assert_same(null, pg_lang_shard_wording($shard, 'son'), 'a value is no key');
	pg_assert_same(array('Not a text of the software 7c1'), pg_lang_wordings('Not a text of the software 7c1'), 'a text no language file has');
}

// Anonymous rows written before a switch are no signed-in activity.
function test_panel_language_switched_firewall_signs()
{
	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/view_waf_log.php');

	pg_assert_contains("pg_lang_wordings('UNKNOWN')", $source, 'the word of every language');
	pg_assert_true(strpos($source, "escape(lang('UNKNOWN'))") === false, 'not the current language\'s alone');
}

// The counter's "Retail customer" account opened before a switch is taken
// again, the current language's first.
function test_panel_language_switched_walkin_account()
{
	$source = pg_test_function_source('local_sale_walkin_account');

	pg_assert_contains("pg_lang_wordings('Retail customer')", $source, 'the name in every language');
	pg_assert_contains("ORDER BY (title = '\" . escape(\$title) . \"') DESC, id ASC", $source, 'the current language\'s first, then the oldest');
}

// A request waiting for the routine's next window says so after a switch.
function test_panel_language_switched_claude_allowance()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/claude.php');

	$key = 'The routine\'s daily run allowance is used up.';

	foreach (array('en', 'tr', 'de') as $code) {
		pg_assert_true(ws_claude_error_is_allowance(lang(array('string' => $key, 'language' => $code))), $code);
	}

	pg_assert_true(!ws_claude_error_is_allowance('claude.ai answered HTTP 500.'), 'another reason');
	pg_assert_true(!ws_claude_error_is_allowance(''), 'none');
	pg_assert_contains('ws_claude_error_is_allowance(ws_claude_config()[\'error\'])', pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/claude.php'), 'the waiting line asks it');
}

// A repeating expense whose till is taken off warns once, whatever language
// the kept reason is in.
function test_panel_language_switched_expense_till_warning()
{
	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/edit_erp_expense.php');

	pg_assert_contains("in_array(\$last_error, pg_lang_wordings('That till or bank account is not active.'), true)", $source, 'the reason is known in every language');
	pg_assert_contains('$till_off && !$told_till_off', $source, 'the second warning asks it');
	pg_assert_contains('h($last_error)', $source, 'and it is worded for the reader');
}

// The folder made for the first collection is found again after a switch,
// though no collection page is in it yet.
function test_panel_language_switched_collections_folder()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/collection_pages.php');

	$row = array('folder_id' => 21, 'folder_name' => 'İçerik koleksiyonları', 'folder_parent' => 12, 'folder_access_control_type' => 'private');
	$names = pg_lang_wordings('Content collections');

	pg_assert_same(21, pg_coll_pages_folder_pick(array($row), $names, 12, array()), 'made in Turkish');
	pg_assert_same(0, pg_coll_pages_folder_pick(array(array('folder_name' => 'Koleksiyon') + $row), $names, 12, array()), 'another folder is not taken');
	pg_assert_contains("pg_lang_wordings('Content collections')", pg_test_function_source('pg_coll_pages_folder_id'), 'the finder asks for every name');
}
