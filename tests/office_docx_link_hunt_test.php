<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for faults found in links on a Word document's text
 * (includes/fn/office_docx_link.php): the longest address counted in
 * characters, as the link window counts it.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// An address of 2048 characters with letters of two bytes is taken; one
// character more is refused, in any letters.
function test_office_docx_link_hunt_length_in_characters()
{
	$base = 'https://example.com/';
	$long = $base . str_repeat('ş', PG_OFFICE_DOCX_LINK_MAX - strlen($base));

	pg_assert_same(PG_OFFICE_DOCX_LINK_MAX, mb_strlen($long, 'UTF-8'), 'the address is 2048 characters');
	pg_assert_same($long, pg_office_docx_link_value($long), 'taken: 2048 characters, more bytes');
	pg_assert_same(null, pg_office_docx_link_value($long . 'ş'), 'refused: 2049 characters');
	pg_assert_same(null, pg_office_docx_link_value($base . str_repeat('a', PG_OFFICE_DOCX_LINK_MAX)), 'refused: a long plain address');
	pg_assert_true(pg_office_docx_format_request(array(array('start' => 0, 'end' => 2, 'set' => array('link' => $long)))) !== null, 'a save asking for it is one');
}
