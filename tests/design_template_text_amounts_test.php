<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The sentences of the shipped design templates name no amount with a
 * currency sign: a site made in another currency would show a figure that is
 * not its own. Sample prices, which stand in for the owner's own list, and
 * the amounts a widget draws are no sentences.
 *
 * Run: php tools/test.php design_template_text_amounts
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// The texts of a template's files that hold an amount with a sign, in words
// that are a rule of the shop or a help line, not a price.
function design_template_text_amounts_found($file)
{
	$found = array();

	foreach (token_get_all((string) file_get_contents($file)) as $token) {
		if (!is_array($token) || ($token[0] !== T_CONSTANT_ENCAPSED_STRING)) {
			continue;
		}

		if (preg_match('/[$€£₺]\s?\d/u', $token[1]) && preg_match('/\b(free|orders? over|all under|under|over|payment|for example|minimum)\b/i', $token[1])) {
			$found[] = basename($file) . ':' . $token[2] . ' ' . $token[1];
		}
	}

	return $found;
}

function test_design_template_sentences_name_no_amount()
{
	$root = PG_FUNCTIONS_DIR . '/includes/design_templates/';
	$found = array();

	foreach (array_merge(glob($root . '*.php'), glob($root . '*/*.php')) as $file) {
		$found = array_merge($found, design_template_text_amounts_found($file));
	}

	pg_assert_same(array(), $found);
}

function test_design_template_store_promises_no_free_shipping()
{
	foreach (array('includes/design_templates/pinegrap-store.php', 'assets/js/style_designer_blocks_store.js') as $file) {
		pg_assert_false(stripos((string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file), 'free shipping') !== false, $file . ': no offer of that kind comes with the template');
	}
}
