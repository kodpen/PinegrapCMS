<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a language added to a site that has been open for a while: what
 * keeps its pages out of the search engines, what a language switched off or
 * a changed source language leaves behind, what the new language's screens
 * say about the records that were there before.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/translate/store.php');
require_once(PG_FUNCTIONS_DIR . '/includes/translate/render.php');

// The software's own words in a widget ("Search products" on a search box
// the layout left unnamed, the payment table's rows) are told from the
// site's texts, so they do not keep the shop out of the search engines.
function test_language_added_later_software_wording()
{
	$index = pg_tr_software_wording_index(array('Search products', 'Up to {var:1} installments by card', '{var:1} {var:2}', '{var:1}%'));

	pg_assert_true(pg_tr_software_wording('Search products', $index), 'a plain wording');
	pg_assert_true(pg_tr_software_wording('Up to 6 installments by card', $index), 'a wording with a value');
	pg_assert_false(pg_tr_software_wording('Our story', $index), 'a text of the site');
	pg_assert_false(pg_tr_software_wording('Up to installments', $index), 'half a wording');
	pg_assert_false(pg_tr_software_wording('20%', $index), 'a wording of values alone fits nothing');
	pg_assert_false(pg_tr_software_wording('', $index), 'no text');
}

// A missing text that is the software's is taken back out of the count and
// leaves the node without the source language's lang mark.
function test_language_added_later_software_wording_is_not_counted()
{
	pg_tr_render_counter('reset');
	pg_tr_render_counter('total');
	pg_tr_render_counter('total');
	pg_tr_render_counter('total', -1);
	$counts = pg_tr_render_counter('get');
	pg_tr_render_counter('reset');

	pg_assert_same(1, $counts['total'], 'one step back');

	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/translate/render.php');
	pg_assert_true(strpos($source, 'if (pg_tr_render_software_text($normalized, $format)) {') !== false, 'asked when no translation is found');
}

// The source language's own row is not on the Languages screen. Its prefix
// stays its own, or changing the source language back puts two languages
// under one address.
function test_language_added_later_source_row_keeps_its_prefix()
{
	$existing = array('de' => array('prefix' => 'de'), 'en' => array('prefix' => 'en'), 'fr' => array('prefix' => 'fr'));

	list($wanted, $stored) = pg_tr_prefixes_posted($existing, array('de' => array('prefix' => 'en'), 'fr' => array('prefix' => 'fr', 'remove' => '1')));
	pg_assert_same(array('en' => 'en', 'de' => 'en'), $wanted, 'the row off the form asks for what it has');

	list($prefixes, $conflicts) = pg_tr_prefixes_settle($wanted, $stored);
	pg_assert_same('en', $prefixes['en'], 'English, now the source, keeps en');
	pg_assert_same('de', $prefixes['de'], 'German falls back to its code');
	pg_assert_same(array(), $conflicts, 'nothing to refuse');

	// A site that already has both under one prefix is put right.
	list($wanted, $stored) = pg_tr_prefixes_posted(array('de' => array('prefix' => 'en'), 'en' => array('prefix' => 'en')), array('de' => array('prefix' => 'en')));
	list($prefixes, $conflicts) = pg_tr_prefixes_settle($wanted, $stored);
	pg_assert_same(array('en' => 'en', 'de' => 'de'), $prefixes, 'the clash is undone');
	pg_assert_same(array(), $conflicts, 'and the save goes through');
}

// A page edited while no language was served kept its "index" answer, so the
// save that serves the language again drops that language's answers.
function test_language_added_later_served_again_drops_the_answers()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/settings/languages.save.php');

	pg_assert_true(strpos($source, "if (!empty(\$translation_values['enabled']) && empty(\$translation_row['enabled'])) {") !== false, 'told from the stored row');
	pg_assert_true(preg_match('/foreach \(\$translation_served_again as \$translation_code\) \{\s+pg_tr_invalidate_pages\(\$translation_code\);/', $source) === 1, 'the answers go');
}

// The open updates of a language that becomes the source are cancelled: they
// sent its texts to a paid engine, to be translated into the language the
// pages are written in.
function test_language_added_later_new_source_cancels_its_jobs()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/settings/languages.save.php');
	$at = strpos($source, 'pg_tr_job_cancel($translation_job[\'id\']);');

	pg_assert_true($at !== false, 'the jobs are cancelled');

	$before = substr($source, max(0, (int) $at - 400), 400);

	pg_assert_contains('$translation_effective_source !== $translation_source_before', $before, 'only when the source changed');
	pg_assert_contains("WHERE language = '\" . e(\$translation_effective_source)", $before, 'only its own');
}
