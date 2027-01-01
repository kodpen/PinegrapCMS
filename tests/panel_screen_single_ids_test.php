<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Ids of a panel page stand once: no field takes the id of the page's own
 * <main>, top bar or foot, and a block drawn twice on a screen has an id a
 * place. The Design examples screen names no drawer it does not draw, and
 * the card of the public request form lets its address break.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/look_examples.php');
require_once(__DIR__ . '/helpers/chain_card.php');
require_once(__DIR__ . '/assistant_chain_card_test.php');

function test_panel_screen_no_field_takes_an_id_of_the_page()
{
	$files = array_merge(
		glob(PG_FUNCTIONS_DIR . '/*.php'),
		glob(PG_FUNCTIONS_DIR . '/includes/templates/*.php'),
		glob(PG_FUNCTIONS_DIR . '/includes/settings/*.php')
	);
	$taken = array();

	foreach ($files as $file) {
		$source = file_get_contents($file);

		if (preg_match('/<(?:input|select|textarea)\b[^>]*\sid="(?:content|header|footer)"|\'id\'\s*=>\s*\'(?:content|header|footer)\',\s*\'name\'/', $source) === 1) {
			$taken[] = basename($file);
		}
	}

	pg_assert_true(count($files) > 300, 'the screens are read');
	pg_assert_same(array(), $taken, 'content, header and footer are the page\'s own');
}

function test_panel_screen_renamed_fields_keep_their_name_and_label()
{
	$dialog = file_get_contents(PG_FUNCTIONS_DIR . '/includes/templates/edit_auto_dialog.php');

	pg_assert_contains('<label for="dialog_content"', $dialog);
	pg_assert_true(preg_match('/\'id\' => \'dialog_content\',\s*\'name\' => \'content\'/', $dialog) === 1, 'the posted name stays');
	pg_assert_contains('document.getElementById("dialog_content")', $dialog, 'its script finds it');

	$template = file_get_contents(PG_FUNCTIONS_DIR . '/whatsapp_template.php');

	pg_assert_contains('for="template_footer"', $template);
	pg_assert_contains('id="template_footer" name="footer"', $template, 'the posted name stays');
	pg_assert_contains("getElementById('template_footer')", file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/whatsapp_template.js'), 'the preview follows it');
}

function test_panel_screen_edoc_connection_has_an_id_a_place()
{
	pg_assert_contains('id="pgsub-edoc-parasut-connection"', pg_edoc_card_connection_html('parasut', 'Paraşüt', true), 'the provider\'s own block');
	pg_assert_contains('id="pgsub-parasut-connection"', pg_edoc_card_connection_html('parasut', 'Paraşüt', true, 'pgsub-parasut-connection'), 'the one under the switch');

	$prep = file_get_contents(PG_FUNCTIONS_DIR . '/includes/settings/prep.php');
	pg_assert_true(preg_match('/\$parasut_card_connection = [^\n]*\'pgsub-parasut-connection\'\);/', $prep) === 1, 'the switch\'s block is drawn with it');
}

function test_panel_screen_design_examples_names_no_missing_drawer()
{
	foreach (array('light', 'phone') as $pane) {
		$html = implode('', array_column(array_merge(pg_look_examples($pane), pg_look_examples_patterns($pane)), 'html'));
		preg_match_all('/data-bs-toggle="drawer" data-bs-target="#([^"]+)"/', $html, $named);

		pg_assert_true(count($named[1]) >= 2, $pane . ': the drawers it draws are still opened');

		foreach (array_unique($named[1]) as $id) {
			pg_assert_true(strpos($html, 'id="' . $id . '"') !== false, $pane . ': the drawer ' . $id . ' is drawn');
		}
	}
}

function test_panel_screen_privacy_request_address_breaks()
{
	// Read as source: the card asks for the site's address constants, which a
	// test must not leave defined for the files after it.
	$source = file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/privacy_request_form.php');
	$card = substr($source, (int) strpos($source, 'function pg_privacy_request_form_card('));

	pg_assert_contains('<div class="flex-grow-1 min-w-0">', $card, 'the text may be narrower than the address');
	pg_assert_contains('<a class="text-break" href="', $card, 'the address breaks');
}

function test_panel_screen_chain_card_drawn_twice()
{
	$files = array('label' => 'Put the PDFs in this channel', 'text' => 'Every member.', 'chosen' => false);
	$out = assistant_chain_card_test_page(array(pg_test_chain_card(array('files' => $files))), <<<'JS'
var ids = function (node) { return node.all().filter(function (one) { return String(one.id || "").indexOf("pg_chain_files_") === 0; }).map(function (one) { return one.id; }); };
var first = ids(window.pgAssistantChain.card(cards[0], given));
var again = JSON.parse(JSON.stringify(cards[0]));
var second = ids(window.pgAssistantChain.card(again, given));
out.counts = [first.length, second.length];
out.apart = first[0] !== second[0];
JS
	);

	if ($out === null) {
		return;
	}

	pg_assert_same(array(1, 1), $out['counts'], 'one note a card');
	pg_assert_true($out['apart'], 'the same chain twice on a page, each note its own id');
}
